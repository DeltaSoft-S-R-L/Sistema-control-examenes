import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import api from '../services/api';
import FormularioDecision from '../components/FormularioDecision';
import { ROLES, tieneRol } from '../utils/auth';
import MotivoInhabilitacionModal from '../components/habilitaciones/MotivoInhabilitacionModal';
import RevocarHabilitacionModal from '../components/habilitaciones/RevocarHabilitacionModal';

const obtenerDatos = (respuesta) => respuesta.data.data || respuesta.data || [];
const estadoNormalizado = (habilitacion) => String(habilitacion?.estado || '').trim().toUpperCase();
const mensajeDeError = (error) => {
  const respuesta = error?.response?.data;
  const mensajeValidacion = respuesta?.errors
    ? Object.values(respuesta.errors).flat().find(Boolean)
    : null;

  return mensajeValidacion || respuesta?.message || null;
};

export default function Habilitaciones() {
  const [examenes, setExamenes] = useState([]);
  const [estudiantes, setEstudiantes] = useState([]);
  const [habilitaciones, setHabilitaciones] = useState([]);
  const solicitudHabilitaciones = useRef(0);
  const [idExamen, setIdExamen] = useState('');
  const [seleccionados, setSeleccionados] = useState([]);
  const [buscar, setBuscar] = useState('');
  const [terminoAplicado, setTerminoAplicado] = useState('');
  const [pagina, setPagina] = useState(1);
  const [totalPaginas, setTotalPaginas] = useState(1);
  const [loading, setLoading] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [revocando, setRevocando] = useState(null);
  const [mensaje, setMensaje] = useState(null);
  const [estudianteMotivo, setEstudianteMotivo] = useState(null);
  const [habilitacionPorRevocar, setHabilitacionPorRevocar] = useState(null);
  const [autorizacion, setAutorizacion] = useState(null);
  const esDocente = tieneRol(ROLES.DOCENTE);

  const cerrarMotivoInhabilitacion = useCallback(() => setEstudianteMotivo(null), []);

  const cargarExamenes = async () => {
    try {
      const respuesta = await api.get('/examenes', { params: { per_page: 100 } });
      setExamenes(obtenerDatos(respuesta));
    } catch (error) {
      console.error('Error al obtener exámenes:', error);
      setMensaje({ tipo: 'danger', texto: 'No se pudieron cargar los exámenes.' });
    }
  };

  const examenActual = useMemo(
    () => examenes.find((examen) => String(examen.id_examen) === String(idExamen)) || null,
    [examenes, idExamen],
  );
  const idAsignaturaExamen = examenActual?.id_asignatura ? Number(examenActual.id_asignatura) : null;

  const cargarEstudiantes = async (termino = '', paginaActual = 1, idAsignatura = null) => {
    try {
      setLoading(true);
      const params = { page: paginaActual, estado: 'ACTIVO' };
      if (termino) params.buscar = termino;
      if (idAsignatura) params.id_asignatura = idAsignatura;

      const respuesta = await api.get('/estudiantes', { params });
      setEstudiantes(obtenerDatos(respuesta));
      setTotalPaginas(respuesta.data.last_page ?? 1);
    } catch (error) {
      console.error('Error al obtener estudiantes:', error);
      setEstudiantes([]);
      setMensaje({ tipo: 'danger', texto: 'No se pudieron cargar los estudiantes.' });
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    cargarExamenes();
  }, []);

  useEffect(() => {
    cargarEstudiantes(terminoAplicado, pagina, idAsignaturaExamen);
  }, [pagina, terminoAplicado, idAsignaturaExamen]);

  const cargarHabilitaciones = useCallback(async () => {
    const numeroSolicitud = ++solicitudHabilitaciones.current;
    if (!idExamen) {
      setHabilitaciones([]);
      return;
    }

    try {
      const respuesta = await api.get('/habilitaciones', {
        // Una sola consulta por examen permite mostrar ambos estados en la tabla.
        params: { id_examen: idExamen, per_page: 1000 },
      });
      if (numeroSolicitud !== solicitudHabilitaciones.current) return;
      setHabilitaciones(obtenerDatos(respuesta));
    } catch (error) {
      if (numeroSolicitud !== solicitudHabilitaciones.current) return;
      console.error('Error al obtener habilitaciones:', error);
      setMensaje({
        tipo: 'danger',
        texto: mensajeDeError(error) || 'No se pudieron cargar las habilitaciones del examen.',
      });
    }
  }, [idExamen]);

  useEffect(() => {
    cargarHabilitaciones();
  }, [cargarHabilitaciones]);

  const idsPagina = useMemo(
    () => estudiantes.map((estudiante) => estudiante.id_estudiante),
    [estudiantes],
  );
  const habilitacionesPorEstudiante = useMemo(
    () => new Map(habilitaciones.map((habilitacion) => [Number(habilitacion.id_estudiante), habilitacion])),
    [habilitaciones],
  );
  const paginaSeleccionada = idsPagina.length > 0 && idsPagina.every((id) => seleccionados.includes(id));

  const cambiarExamen = (event) => {
    solicitudHabilitaciones.current += 1;
    setAutorizacion(null);
    setIdExamen(event.target.value);
    setHabilitaciones([]);
    setPagina(1);
    setSeleccionados([]);
    setMensaje(null);
  };

  const alternarEstudiante = (id) => {
    setSeleccionados((actuales) => (
      actuales.includes(id)
        ? actuales.filter((seleccionado) => seleccionado !== id)
        : [...actuales, id]
    ));
  };

  const alternarPagina = () => {
    setSeleccionados((actuales) => (
      paginaSeleccionada
        ? actuales.filter((id) => !idsPagina.includes(id))
        : [...new Set([...actuales, ...idsPagina])]
    ));
  };

  const buscarEstudiantes = (event) => {
    event.preventDefault();
    setPagina(1);
    setTerminoAplicado(buscar);
  };

  const habilitarSeleccionados = async () => {
    if (!idExamen || seleccionados.length === 0) return;

    const idExamenGuardado = Number(idExamen);
    setGuardando(true);
    setMensaje(null);

    const estadosPrevios = seleccionados.map((idEstudiante) => ({
      idEstudiante,
      habilitacion: habilitacionesPorEstudiante.get(Number(idEstudiante)),
    }));
    const yaHabilitados = estadosPrevios.filter(
      ({ habilitacion }) => estadoNormalizado(habilitacion) === 'HABILITADO',
    ).length;
    const porActualizar = estadosPrevios.filter(
      ({ habilitacion }) => estadoNormalizado(habilitacion) === 'NO_HABILITADO',
    );
    if (esDocente && porActualizar.length) {
      setMensaje({ tipo: 'warning', texto: 'Use Autorizar excepción en cada estudiante inhabilitado para registrar el motivo.' });
      setGuardando(false);
      return;
    }
    const porCrear = estadosPrevios.filter(({ habilitacion }) => !habilitacion);

    const operaciones = [
      ...porActualizar.map(({ idEstudiante, habilitacion }) => ({
        idEstudiante,
        request: api.patch(
          `/habilitaciones/${habilitacion.id_habilitacion}`,
          { estado: 'HABILITADO' },
        ),
      })),
      ...porCrear.map(({ idEstudiante }) => ({
        idEstudiante,
        request: api.post('/habilitaciones', {
          id_estudiante: idEstudiante,
          id_examen: idExamenGuardado,
          estado: 'HABILITADO',
        }),
      })),
    ];
    const resultados = await Promise.allSettled(operaciones.map(({ request }) => request));

    const exitosas = resultados.filter((resultado) => resultado.status === 'fulfilled').length;
    const reactivadas = resultados
      .slice(0, porActualizar.length)
      .filter((resultado) => resultado.status === 'fulfilled').length;
    const creadas = exitosas - reactivadas;
    const fallidas = resultados.length - exitosas;
    const guardadas = resultados.flatMap((resultado, indice) => {
      if (resultado.status !== 'fulfilled') return [];

      const datos = resultado.value?.data?.data || resultado.value?.data || {};
      const idEstudiante = operaciones[indice].idEstudiante;
      const anterior = estadosPrevios.find(
        (estado) => Number(estado.idEstudiante) === Number(idEstudiante),
      )?.habilitacion;

      return [{
        ...anterior,
        ...datos,
        id_estudiante: Number(datos.id_estudiante ?? idEstudiante),
        id_examen: Number(datos.id_examen ?? idExamenGuardado),
        estado: datos.estado ?? 'HABILITADO',
      }];
    });

    if (guardadas.length > 0) {
      // Invalida consultas anteriores y refleja de inmediato lo confirmado por el servidor.
      solicitudHabilitaciones.current += 1;
      setHabilitaciones((actuales) => {
        const porEstudiante = new Map(
          actuales.map((habilitacion) => [Number(habilitacion.id_estudiante), habilitacion]),
        );
        guardadas.forEach((habilitacion) => {
          const idEstudiante = Number(habilitacion.id_estudiante);
          porEstudiante.set(idEstudiante, { ...porEstudiante.get(idEstudiante), ...habilitacion });
        });
        return Array.from(porEstudiante.values());
      });
    }

    const detalleError = resultados
      .filter((resultado) => resultado.status === 'rejected')
      .map((resultado) => mensajeDeError(resultado.reason))
      .find(Boolean);

    if (exitosas > 0 || yaHabilitados > 0) {
      setSeleccionados([]);
    }

    setMensaje({
      tipo: fallidas ? 'warning' : 'success',
      texto: [
        exitosas ? `Se habilitaron ${exitosas} estudiante(s) (${creadas} nuevos, ${reactivadas} reactivados).` : '',
        yaHabilitados ? `${yaHabilitados} ya estaban habilitados.` : '',
        fallidas ? `${fallidas} no se pudieron habilitar; ${detalleError || 'revise sus estados o vuelva a intentarlo.'}` : '',
      ].filter(Boolean).join(' '),
    });
    setGuardando(false);
    await cargarHabilitaciones();
  };

  const revocarHabilitacion = async (habilitacion, { tipo, detalle }) => {
    const nombre = `${habilitacion.estudiante?.nombre ?? ''} ${habilitacion.estudiante?.apellido ?? ''}`.trim();
    setRevocando(habilitacion.id_habilitacion);
    setMensaje(null);
    try {
      await api.patch(`/habilitaciones/${habilitacion.id_habilitacion}`, {
        estado: 'NO_HABILITADO',
        motivo_tipo: tipo,
        motivo_detalle: detalle,
      });
      setHabilitaciones((actuales) => actuales.map((actual) => (
        actual.id_habilitacion === habilitacion.id_habilitacion
          ? { ...actual, estado: 'NO_HABILITADO', motivo_tipo: tipo, motivo_detalle: detalle, motivo: detalle }
          : actual
      )));
      setMensaje({ tipo: 'success', texto: `Se revocó la habilitación de ${nombre || 'el estudiante'}.` });
      setHabilitacionPorRevocar(null);
    } catch (error) {
      console.error('Error al revocar habilitación:', error);
      const respuesta = error.response?.data;
      const mensajeValidacion = respuesta?.errors
        ? Object.values(respuesta.errors).flat().find(Boolean)
        : null;
      setMensaje({
        tipo: 'danger',
        texto: mensajeValidacion || respuesta?.message || 'No se pudo revocar la habilitación. Intente nuevamente.',
      });
    } finally {
      setRevocando(null);
    }
  };

  return (
    <div>
      <div className="mb-4">
        <h2 className="fw-bold mb-1">Habilitaciones</h2>
        <p className="text-muted mb-0">Seleccione los estudiantes que podrán rendir un examen.</p>
      </div>

      {mensaje && (
        <div className={`alert alert-${mensaje.tipo} alert-dismissible fade show`} role="alert">
          {mensaje.texto}
          <button type="button" className="btn-close" aria-label="Cerrar" onClick={() => setMensaje(null)} />
        </div>
      )}

      <div className="card border-0 shadow-sm rounded-3 mb-4">
        <div className="card-body row g-3 align-items-end">
          <div className="col-12 col-md-7">
            <label htmlFor="examen" className="form-label fw-semibold">Examen</label>
            <select id="examen" className="form-select" value={idExamen} onChange={cambiarExamen} disabled={guardando}>
              <option value="">Seleccione un examen</option>
              {examenes.map((examen) => (
                <option key={examen.id_examen} value={examen.id_examen}>
                  {examen.nombre} — {String(examen.fecha || '').slice(0, 10)}
                </option>
              ))}
            </select>
          </div>
          <div className="col-12 col-md-5">
            <button
              type="button"
              className="btn btn-primary w-100"
              disabled={!idExamen || seleccionados.length === 0 || guardando}
              onClick={habilitarSeleccionados}
            >
              {guardando ? 'Habilitando...' : `Habilitar seleccionados${seleccionados.length ? ` (${seleccionados.length})` : ''}`}
            </button>
          </div>
        </div>
      </div>

      <div className="card border-0 shadow-sm rounded-3">
        <div className="card-header bg-white border-0 px-4 pt-4">
          <div className="d-flex flex-wrap justify-content-between gap-3 align-items-center">
            <div>
              <h5 className="fw-bold mb-1">Estudiantes activos</h5>
              <p className="text-muted small mb-0">Marque uno o varios estudiantes para habilitarlos.</p>
            </div>
            <form className="d-flex gap-2" onSubmit={buscarEstudiantes}>
              <input
                className="form-control"
                value={buscar}
                onChange={(event) => setBuscar(event.target.value)}
                placeholder="Nombre, CI o código"
                aria-label="Buscar estudiantes"
              />
              <button className="btn btn-outline-primary" type="submit">Buscar</button>
            </form>
          </div>
        </div>

        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  <th className="ps-4" style={{ width: '48px' }}>
                    <input
                      className="form-check-input"
                      type="checkbox"
                      checked={paginaSeleccionada}
                      onChange={alternarPagina}
                      disabled={loading || idsPagina.length === 0}
                      aria-label="Seleccionar todos los estudiantes de esta página"
                    />
                  </th>
                  <th>Código</th>
                  <th>CI</th>
                  <th>Nombre completo</th>
                  <th>Correo</th>
                  <th>Estado</th>
                  <th className="text-end pe-4">Motivo</th>
                </tr>
              </thead>
              <tbody>
                {loading ? (
                  <tr><td colSpan="7" className="text-center py-5">Cargando estudiantes...</td></tr>
                ) : estudiantes.length === 0 ? (
                  <tr><td colSpan="7" className="text-center py-5 text-muted">No se encontraron estudiantes activos.</td></tr>
                ) : estudiantes.map((estudiante) => (
                  (() => {
                    const habilitacion = habilitacionesPorEstudiante.get(Number(estudiante.id_estudiante));
                    const estado = estadoNormalizado(habilitacion);
                    const inhabilitado = estado === 'NO_HABILITADO';
                    return <tr key={estudiante.id_estudiante}>
                    <td className="ps-4">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        checked={seleccionados.includes(estudiante.id_estudiante)}
                        onChange={() => alternarEstudiante(estudiante.id_estudiante)}
                        aria-label={`Seleccionar a ${estudiante.nombre} ${estudiante.apellido}`}
                      />
                    </td>
                    <td className="fw-semibold text-primary">{estudiante.codigo_universitario}</td>
                    <td>{estudiante.ci}</td>
                    <td>{estudiante.nombre} {estudiante.apellido}</td>
                    <td className="text-muted">{estudiante.correo || '-'}</td>
                    <td>
                      {inhabilitado ? (
                        <span className="badge text-bg-danger"><i className="bi bi-person-x-fill me-1" aria-hidden="true" />Inhabilitado</span>
                      ) : estado === 'HABILITADO' ? (
                        <span className="badge text-bg-success">Habilitado</span>
                      ) : <span className="text-muted">—</span>}
                    </td>
                    <td className="text-end pe-4">
                      {inhabilitado && (
                        <button type="button" className="btn btn-sm btn-outline-danger" onClick={() => setEstudianteMotivo({ estudiante, habilitacion })}>
                          Ver motivo
                        </button>
                      )}
                      {esDocente && inhabilitado && (
                        <button type="button" className="btn btn-sm btn-outline-primary ms-2"
                          onClick={() => setAutorizacion({ ...habilitacion, estudiante })}>
                          Autorizar excepción
                        </button>
                      )}
                    </td>
                  </tr>;
                  })()
                ))}
              </tbody>
            </table>
          </div>
        </div>

        {!loading && totalPaginas > 1 && (
          <div className="card-footer bg-white border-0 d-flex justify-content-center gap-2 py-3">
            <button className="btn btn-sm btn-outline-secondary" disabled={pagina === 1} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button>
            <span className="align-self-center small text-muted">Página {pagina} de {totalPaginas}</span>
            <button className="btn btn-sm btn-outline-secondary" disabled={pagina === totalPaginas} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button>
          </div>
        )}
      </div>

      <div className="card border-0 shadow-sm rounded-3 mt-4">
        <div className="card-header bg-white border-0 px-4 pt-4">
          <h5 className="fw-bold mb-1">Habilitaciones vigentes</h5>
          <p className="text-muted small mb-0">Revoque el acceso de un estudiante al examen seleccionado.</p>
        </div>
        <div className="card-body p-0">
          {!idExamen ? (
            <p className="text-center text-muted py-4 mb-0">Seleccione un examen para consultar sus habilitaciones.</p>
          ) : !habilitaciones.some((habilitacion) => estadoNormalizado(habilitacion) === 'HABILITADO') ? (
            <p className="text-center text-muted py-4 mb-0">No hay habilitaciones vigentes para este examen.</p>
          ) : (
            <div className="table-responsive">
              <table className="table table-hover align-middle mb-0">
                <thead className="table-light">
                  <tr><th className="ps-4">Código</th><th>CI</th><th>Estudiante</th><th>Correo</th><th className="text-end pe-4">Acción</th></tr>
                </thead>
                <tbody>
                  {habilitaciones.filter((habilitacion) => estadoNormalizado(habilitacion) === 'HABILITADO').map((habilitacion) => {
                    const estudiante = habilitacion.estudiante || {};
                    return (
                      <tr key={habilitacion.id_habilitacion}>
                        <td className="ps-4 fw-semibold text-primary">{estudiante.codigo_universitario || '-'}</td>
                        <td>{estudiante.ci || '-'}</td>
                        <td>{estudiante.nombre} {estudiante.apellido}</td>
                        <td className="text-muted">{estudiante.correo || '-'}</td>
                        <td className="text-end pe-4">
                          <button
                            type="button"
                            className="btn btn-sm btn-outline-danger"
                            disabled={revocando !== null}
                            onClick={() => setHabilitacionPorRevocar(habilitacion)}
                          >
                            {revocando === habilitacion.id_habilitacion ? 'Revocando...' : 'Revocar'}
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>


      {autorizacion && (
        <FormularioDecision key={autorizacion.id_habilitacion} modal
          titulo="Autorizar excepción"
          detalle={`${autorizacion.estudiante.nombre} ${autorizacion.estudiante.apellido} · ${examenes.find((examen) => String(examen.id_examen) === String(idExamen))?.nombre}`}
          campo="motivo" etiqueta="Motivo de autorización" limite={500}
          ruta={`/habilitaciones/${autorizacion.id_habilitacion}/autorizacion-excepcional`}
          onClose={() => setAutorizacion(null)}
          onSaved={() => {
            setAutorizacion(null);
            setMensaje({ tipo: 'success', texto: 'La autorización excepcional quedó registrada.' });
            cargarHabilitaciones();
          }} />
      )}
      {estudianteMotivo && (
        <MotivoInhabilitacionModal
          estudiante={estudianteMotivo.estudiante}
          motivo={estudianteMotivo.habilitacion.motivo}
          onClose={cerrarMotivoInhabilitacion}
        />
      )}
      <RevocarHabilitacionModal
        habilitacion={habilitacionPorRevocar}
        guardando={Boolean(revocando)}
        onClose={() => { if (!revocando) setHabilitacionPorRevocar(null); }}
        onConfirm={(motivo) => revocarHabilitacion(habilitacionPorRevocar, motivo)}
      />
    </div>
  );
}
