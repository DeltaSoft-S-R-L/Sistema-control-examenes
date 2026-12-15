import React, { useCallback, useEffect, useMemo, useState } from 'react';
import api from '../../services/api';

export default function ControladoresExamenModal({ isOpen, examen, onClose }) {
  const [asignaciones, setAsignaciones] = useState([]);
  const [candidatos, setCandidatos] = useState([]);
  const [ambientes, setAmbientes] = useState([]);
  const [idUsuarioNuevo, setIdUsuarioNuevo] = useState('');
  const [idAmbienteNuevo, setIdAmbienteNuevo] = useState('');
  const [loading, setLoading] = useState(false);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const examenId = examen?.id_examen;

  const cargar = useCallback(async () => {
    if (!examenId) return;
    setLoading(true);
    setError('');
    try {
      const [respuestaAsignados, respuestaCandidatos] = await Promise.all([
        api.get(`/examenes/${examenId}/controladores`),
        api.get(`/examenes/${examenId}/controladores/candidatos`),
      ]);
      setAsignaciones(respuestaAsignados.data?.data || []);
      setAmbientes(respuestaAsignados.data?.ambientes || []);
      setCandidatos(respuestaCandidatos.data?.data || []);
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo cargar la lista de controladores.');
    } finally {
      setLoading(false);
    }
  }, [examenId]);

  useEffect(() => {
    if (!isOpen || !examenId) return undefined;
    let vigente = true;
    Promise.resolve().then(() => {
      if (vigente) cargar();
    });
    return () => {
      vigente = false;
    };
  }, [isOpen, examenId, cargar]);

  const paresAsignados = useMemo(
    () => new Set(asignaciones.map((item) => `${item.id_usuario}:${item.id_asignacion_ambiente || ''}`)),
    [asignaciones],
  );
  const candidatosParaAula = candidatos.filter((usuario) => (
    !idAmbienteNuevo || !paresAsignados.has(`${usuario.id_usuario}:${idAmbienteNuevo}`)
  ));
  const candidatosDisponibles = candidatosParaAula.filter((usuario) => usuario.disponible !== false);
  const candidatosNoDisponibles = candidatosParaAula.filter((usuario) => usuario.disponible === false);

  const horarioConflicto = (conflicto) => {
    if (!conflicto) return '';
    const fin = conflicto.fecha_fin && conflicto.fecha_fin !== conflicto.fecha
      ? `${conflicto.fecha_fin} ${conflicto.hora_fin}`
      : conflicto.hora_fin;
    return `${conflicto.fecha} ${conflicto.hora_inicio}–${fin}`;
  };

  const agregar = async (event) => {
    event.preventDefault();
    if (!idUsuarioNuevo || !idAmbienteNuevo) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.post(`/examenes/${examen.id_examen}/controladores`, {
        id_usuario: Number(idUsuarioNuevo),
        id_asignacion_ambiente: Number(idAmbienteNuevo),
      });
      setIdUsuarioNuevo('');
      setMensaje('Controlador asignado correctamente.');
      await cargar();
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo asignar el controlador.');
    } finally {
      setGuardando(false);
    }
  };

  const cambiar = async (asignacion, idUsuario, idAsignacionAmbiente) => {
    if (!idUsuario || !idAsignacionAmbiente) return;
    if (Number(idUsuario) === Number(asignacion.id_usuario)
      && Number(idAsignacionAmbiente) === Number(asignacion.id_asignacion_ambiente)) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.patch(`/examenes/${examen.id_examen}/controladores/${asignacion.id_controlador_examen}`, {
        id_usuario: Number(idUsuario),
        id_asignacion_ambiente: Number(idAsignacionAmbiente),
      });
      setMensaje('Asignación actualizada correctamente.');
      await cargar();
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo modificar la asignación.');
    } finally {
      setGuardando(false);
    }
  };

  const retirar = async (asignacion) => {
    const nombre = [asignacion.usuario?.nombre, asignacion.usuario?.apellido].filter(Boolean).join(' ');
    if (!window.confirm(`¿Retirar a ${nombre || 'este controlador'} del examen?`)) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.delete(`/examenes/${examen.id_examen}/controladores/${asignacion.id_controlador_examen}`);
      setMensaje('Controlador retirado del examen.');
      await cargar();
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo retirar el controlador.');
    } finally {
      setGuardando(false);
    }
  };

  if (!isOpen || !examen) return null;

  return (
    <div className="modal fade show d-block" role="dialog" aria-modal="true" aria-labelledby="controladores-examen-title" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
      <div className="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div className="modal-content border-0 rounded-4 shadow-lg">
          <div className="modal-header bg-light">
            <div>
              <h5 className="modal-title fw-bold mb-0" id="controladores-examen-title">
                <i className="bi bi-people me-2 text-primary"></i>Controladores del examen
              </h5>
              <small className="text-muted">{examen.nombre} · {examen.asignatura?.nombre || 'Asignatura'}</small>
            </div>
            <button type="button" className="btn-close" onClick={onClose} aria-label="Cerrar"></button>
          </div>
          <div className="modal-body p-4">
            {error && <div className="alert alert-danger py-2" role="alert">{error}</div>}
            {mensaje && <div className="alert alert-success py-2" role="status">{mensaje}</div>}

            <form className="row g-2 align-items-end mb-4" onSubmit={agregar}>
              <div className="col-12 col-md-5">
                <label className="form-label fw-semibold" htmlFor="nuevo-controlador-ambiente">Aula de destino</label>
                <select
                  id="nuevo-controlador-ambiente"
                  className="form-select"
                  value={idAmbienteNuevo}
                  onChange={(event) => {
                    setIdAmbienteNuevo(event.target.value);
                    setIdUsuarioNuevo('');
                  }}
                  disabled={loading || guardando || ambientes.length === 0}
                  required
                >
                  <option value="">{ambientes.length ? 'Seleccione un aula del examen' : 'El examen no tiene aulas asignadas'}</option>
                  {ambientes.map((asignacion) => (
                    <option key={asignacion.id_asignacion_ambiente} value={asignacion.id_asignacion_ambiente}>
                      {asignacion.ambiente?.nombre || 'Aula'} · {asignacion.ambiente?.codigo || `#${asignacion.id_ambiente}`}
                    </option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-5">
                <label className="form-label fw-semibold" htmlFor="nuevo-controlador">Agregar controlador</label>
                <select
                  id="nuevo-controlador"
                  className="form-select"
                  value={idUsuarioNuevo}
                  onChange={(event) => setIdUsuarioNuevo(event.target.value)}
                  disabled={loading || guardando || !idAmbienteNuevo || candidatosParaAula.length === 0}
                >
                  <option value="">{candidatosDisponibles.length ? 'Seleccione un controlador disponible' : 'No hay controladores disponibles'}</option>
                  {candidatosParaAula.map((usuario) => (
                    <option
                      key={usuario.id_usuario}
                      value={usuario.id_usuario}
                      disabled={usuario.disponible === false}
                    >
                      {usuario.disponible === false ? 'No disponible' : 'Disponible'} · {usuario.nombre} {usuario.apellido} · {usuario.correo}
                      {usuario.conflicto_horario ? ` · ${horarioConflicto(usuario.conflicto_horario)}` : ''}
                    </option>
                  ))}
                </select>
                {candidatosNoDisponibles.length > 0 && (
                  <div className="small text-warning-emphasis mt-1" role="status">
                    {candidatosNoDisponibles.length} controlador(es) no disponible(s):{' '}
                    {candidatosNoDisponibles.map((usuario) => (
                      `${usuario.nombre} ${usuario.apellido} (${horarioConflicto(usuario.conflicto_horario)})`
                    )).join('; ')}.
                  </div>
                )}
              </div>
              <div className="col-12 col-md-2 d-grid">
                <button type="submit" className="btn btn-primary" disabled={!idUsuarioNuevo || !idAmbienteNuevo || guardando}>
                  <i className="bi bi-person-plus me-1"></i>Agregar
                </button>
              </div>
            </form>

            <h6 className="fw-semibold">Personal asignado</h6>
            {loading ? (
              <div className="text-center text-muted py-4"><span className="spinner-border spinner-border-sm me-2"></span>Cargando controladores…</div>
            ) : asignaciones.length === 0 ? (
              <p className="text-muted border rounded p-3 mb-0">Aún no hay controladores asignados a este examen.</p>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle">
                  <thead className="table-light"><tr><th>Controlador</th><th>Aula asignada</th><th>Correo</th><th className="text-end">Acciones</th></tr></thead>
                  <tbody>
                    {asignaciones.map((asignacion) => {
                      const nombre = [asignacion.usuario?.nombre, asignacion.usuario?.apellido].filter(Boolean).join(' ');
                      const asignacionId = String(asignacion.id_asignacion_ambiente || '');
                      const usuariosEnAula = new Set(asignaciones
                        .filter((otra) => otra.id_controlador_examen !== asignacion.id_controlador_examen
                          && String(otra.id_asignacion_ambiente || '') === asignacionId)
                        .map((otra) => Number(otra.id_usuario)));
                      const opciones = candidatos.filter((usuario) => (
                        Number(usuario.id_usuario) === Number(asignacion.id_usuario)
                        || !usuariosEnAula.has(Number(usuario.id_usuario))
                      ));
                      return (
                        <tr key={asignacion.id_controlador_examen}>
                          <td>
                            <label className="visually-hidden" htmlFor={`controlador-${asignacion.id_controlador_examen}`}>Modificar controlador</label>
                            <select
                              id={`controlador-${asignacion.id_controlador_examen}`}
                              className="form-select form-select-sm"
                              value={asignacion.id_usuario}
                              disabled={guardando}
                              onChange={(event) => cambiar(asignacion, event.target.value, asignacionId)}
                            >
                              {opciones.map((usuario) => (
                                <option
                                  key={usuario.id_usuario}
                                  value={usuario.id_usuario}
                                  disabled={usuario.disponible === false
                                    && Number(usuario.id_usuario) !== Number(asignacion.id_usuario)}
                                >
                                  {Number(usuario.id_usuario) === Number(asignacion.id_usuario) ? 'Ya asignado' : (usuario.disponible === false ? 'No disponible' : 'Disponible')} · {usuario.nombre} {usuario.apellido}
                                </option>
                              ))}
                            </select>
                            <small className="text-muted">{nombre}</small>
                          </td>
                          <td>
                            <label className="visually-hidden" htmlFor={`ambiente-${asignacion.id_controlador_examen}`}>Aula del controlador {nombre}</label>
                            <select
                              id={`ambiente-${asignacion.id_controlador_examen}`}
                              className="form-select form-select-sm"
                              value={asignacionId}
                              disabled={guardando}
                              onChange={(event) => cambiar(asignacion, asignacion.id_usuario, event.target.value)}
                            >
                              <option value="">Asignar aula</option>
                              {ambientes.map((ambiente) => (
                                <option key={ambiente.id_asignacion_ambiente} value={ambiente.id_asignacion_ambiente}>
                                  {ambiente.ambiente?.nombre || 'Aula'} · {ambiente.ambiente?.codigo || `#${ambiente.id_ambiente}`}
                                </option>
                              ))}
                            </select>
                          </td>
                          <td className="small">{asignacion.usuario?.correo || '—'}</td>
                          <td className="text-end">
                            <button type="button" className="btn btn-sm btn-outline-danger" disabled={guardando} onClick={() => retirar(asignacion)} aria-label={`Retirar ${nombre}`}>
                              <i className="bi bi-person-dash me-1"></i>Retirar
                            </button>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
            <div className="small text-muted mt-3">Cada controlador queda limitado al aula que muestra su asignación. El acceso se valida desde el servidor.</div>
          </div>
          <div className="modal-footer">
            <button type="button" className="btn btn-outline-secondary" onClick={onClose}>Cerrar</button>
          </div>
        </div>
      </div>
    </div>
  );
}
