import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import api from '../services/api';
import FormularioDecision from '../components/FormularioDecision';
import { ROLES, tieneRol } from '../utils/auth';
import MotivoInhabilitacionModal from '../components/habilitaciones/MotivoInhabilitacionModal';
import RevocarHabilitacionModal from '../components/habilitaciones/RevocarHabilitacionModal';
import ImportarEstudiantesModal from '../components/estudiantes/ImportarEstudiantesModal';
import DistribuirAulasModal from '../components/habilitaciones/DistribuirAulasModal';
import { eliminarDecisionesOffline, guardarCacheOffline, guardarDecisionOffline, leerCacheOffline, listarDecisionesOffline } from '../services/offlineHabilitaciones';
import { getUsuario } from '../utils/auth';
import useMateriaEnRuta from '../utils/useMateriaEnRuta';

const obtenerDatos = (respuesta) => respuesta.data.data || respuesta.data || [];
const estadoNormalizado = (habilitacion) => String(habilitacion?.estado || '').trim().toUpperCase();
const estadoVisible = (habilitacion) => habilitacion?.estado_asistencia || estadoNormalizado(habilitacion) || 'PENDIENTE';
const claveOffline = (usuario, tipo, valores = {}) => `${usuario?.id_usuario || 'anon'}:${tipo}:${JSON.stringify(valores)}`;

const estadosExamen = {
  PENDIENTE: { etiqueta: 'Pendiente', clase: 'secondary' },
  HABILITADO: { etiqueta: 'Habilitado', clase: 'success' },
  NO_HABILITADO: { etiqueta: 'Inhabilitado', clase: 'danger' },
  AUSENTE: { etiqueta: 'Ausente', clase: 'warning' },
  EN_SALA: { etiqueta: 'En sala', clase: 'primary' },
  EXPULSADO: { etiqueta: 'Expulsado', clase: 'danger' },
};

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
  const solicitudEstudiantes = useRef(0);
  const solicitudHabilitaciones = useRef(0);
  const [examenSeleccionado, setExamenSeleccionado] = useState(null);
  const [mostrarDistribucion, setMostrarDistribucion] = useState(false);
  const [seleccionados, setSeleccionados] = useState([]);
  const [buscar, setBuscar] = useState('');
  const [terminoAplicado, setTerminoAplicado] = useState('');
  const [filtroEstado, setFiltroEstado] = useState('TODOS');
  const [pagina, setPagina] = useState(1);
  const [totalPaginas, setTotalPaginas] = useState(1);
  const [loading, setLoading] = useState(true);
  const [cargandoHabilitaciones, setCargandoHabilitaciones] = useState(false);
  const [guardando, setGuardando] = useState(false);
  const [revocando, setRevocando] = useState(null);
  const [mensaje, setMensaje] = useState(null);
  const [estudianteMotivo, setEstudianteMotivo] = useState(null);
  const [habilitacionPorRevocar, setHabilitacionPorRevocar] = useState(null);
  const [autorizacion, setAutorizacion] = useState(null);
  const [materiasDocente, setMateriasDocente] = useState([]);
  const [cargandoMaterias, setCargandoMaterias] = useState(false);
  const [mostrarImportar, setMostrarImportar] = useState(false);
  const [decisionesPendientes, setDecisionesPendientes] = useState(0);
  const [conexionDisponible, setConexionDisponible] = useState(navigator.onLine);
  const esDocente = tieneRol(ROLES.DOCENTE);
  const [idMateria, cambiarMateria] = useMateriaEnRuta(materiasDocente, esDocente);
  const idExamen = examenSeleccionado?.idMateria === idMateria ? examenSeleccionado.id : '';
  const usuarioActual = getUsuario();

  const actualizarPendientes = useCallback(async () => {
    if (!usuarioActual?.id_usuario) return;
    try {
      setDecisionesPendientes((await listarDecisionesOffline(usuarioActual.id_usuario)).length);
    } catch (error) {
      console.error('No se pudo leer la cola offline:', error);
    }
  }, [usuarioActual?.id_usuario]);

  const sincronizarDecisiones = useCallback(async () => {
    if (!navigator.onLine || !usuarioActual?.id_usuario) return;
    const pendientes = await listarDecisionesOffline(usuarioActual.id_usuario);
    if (!pendientes.length) return;
    const { data } = await api.post('/habilitaciones/sincronizar', {
      decisiones: pendientes.map(({ client_id, id_examen, id_estudiante, estado, motivo_tipo, motivo_detalle, creada_en }) => ({
        client_id, id_examen, id_estudiante, estado, motivo_tipo, motivo_detalle, creada_en,
      })),
    });
    const resueltas = (data.resultados || []).filter(({ estado }) => ['SINCRONIZADO', 'CONFLICTO'].includes(estado)).map(({ client_id }) => client_id);
    await eliminarDecisionesOffline(resueltas);
    await actualizarPendientes();
    if (resueltas.length) {
      setMensaje({ tipo: 'success', texto: `Se sincronizaron ${resueltas.length} decisión(es). Las inhabilitaciones prevalecieron ante decisiones contradictorias.` });
      await cargarHabilitaciones(false);
    }
  }, [usuarioActual?.id_usuario, actualizarPendientes]);

  useEffect(() => {
    const online = () => { setConexionDisponible(true); sincronizarDecisiones().catch((error) => console.error('Error al sincronizar decisiones offline:', error)); };
    const offline = () => setConexionDisponible(false);
    window.addEventListener('online', online);
    window.addEventListener('offline', offline);
    actualizarPendientes();
    if (navigator.onLine) sincronizarDecisiones().catch((error) => console.error('Error al sincronizar decisiones offline:', error));
    return () => { window.removeEventListener('online', online); window.removeEventListener('offline', offline); };
  }, [sincronizarDecisiones, actualizarPendientes]);

  const cerrarMotivoInhabilitacion = useCallback(() => setEstudianteMotivo(null), []);

  const cargarExamenes = async (signal) => {
    const params = { per_page: 100, ...(idMateria ? { id_asignatura: idMateria } : {}) };
    try {
      const respuesta = await api.get('/examenes', { params, signal });
      if (!signal.aborted) {
        setExamenes(obtenerDatos(respuesta));
        await guardarCacheOffline(claveOffline(getUsuario(), 'examenes', params), obtenerDatos(respuesta));
      }
    } catch (error) {
      if (signal.aborted) return;
      const cache = await leerCacheOffline(claveOffline(getUsuario(), 'examenes', params));
      if (signal.aborted) return;
      if (cache) { setExamenes(cache); return; }
      console.error('Error al obtener exámenes:', error);
      setMensaje({ tipo: 'danger', texto: 'No se pudieron cargar los exámenes.' });
    }
  };

  const examenActual = useMemo(
    () => examenes.find((examen) => String(examen.id_examen) === String(idExamen)) || null,
    [examenes, idExamen],
  );
  const idAsignaturaExamen = examenActual?.id_asignatura ? Number(examenActual.id_asignatura) : null;
  const idAsignaturaConsulta = esDocente ? Number(idMateria) || null : idAsignaturaExamen;
  const examenesVisibles = esDocente
    ? examenes.filter((examen) => String(examen.id_asignatura) === idMateria)
    : examenes;
  const consultandoEstudiantes = Boolean(idExamen || idMateria);
  const columnas = idExamen ? 10 : 6;

  const cargarEstudiantes = async (termino, paginaActual, idAsignatura, soloActivos) => {
    const numeroSolicitud = ++solicitudEstudiantes.current;
    try {
      setLoading(true);
      const params = { page: paginaActual };
      if (soloActivos) params.estado = 'ACTIVO';
      if (termino) params.buscar = termino;
      if (idAsignatura) params.id_asignatura = idAsignatura;
      if (!esDocente && idExamen) params.id_examen = idExamen;

      const respuesta = await api.get('/estudiantes', { params });
      if (numeroSolicitud !== solicitudEstudiantes.current) return;
      setEstudiantes(obtenerDatos(respuesta));
      setTotalPaginas(respuesta.data.last_page ?? 1);
      await guardarCacheOffline(claveOffline(usuarioActual, 'estudiantes', { ...params, id_examen: idExamen || '' }), {
        estudiantes: obtenerDatos(respuesta), last_page: respuesta.data.last_page ?? 1,
      });
    } catch (error) {
      if (numeroSolicitud !== solicitudEstudiantes.current) return;
      console.error('Error al obtener estudiantes:', error);
      const cache = await leerCacheOffline(claveOffline(usuarioActual, 'estudiantes', { page: paginaActual, ...(soloActivos ? { estado: 'ACTIVO' } : {}), ...(termino ? { buscar: termino } : {}), ...(idAsignatura ? { id_asignatura: idAsignatura } : {}), id_examen: idExamen || '' }));
      if (numeroSolicitud !== solicitudEstudiantes.current) return;
      if (cache) { setEstudiantes(cache.estudiantes); setTotalPaginas(cache.last_page); return; }
      setEstudiantes([]);
      setMensaje({ tipo: 'danger', texto: 'No se pudieron cargar los estudiantes.' });
    } finally {
      if (numeroSolicitud === solicitudEstudiantes.current) setLoading(false);
    }
  };

  useEffect(() => {
    const controller = new AbortController();
    cambiarExamen('');
    setExamenes([]);
    setBuscar('');
    setTerminoAplicado('');
    if (!esDocente || idMateria) cargarExamenes(controller.signal);
    return () => controller.abort();
  }, [esDocente, idMateria]);

  useEffect(() => {
    if (!esDocente) return undefined;
    let vigente = true;

    const cargarMaterias = async () => {
      try {
        setCargandoMaterias(true);
        const respuesta = await api.get('/docente/mis-materias');
        if (vigente) setMateriasDocente(respuesta.data.materias || []);
      } catch (error) {
        console.error('Error al obtener materias del docente:', error);
        if (vigente) setMateriasDocente([]);
      } finally {
        if (vigente) setCargandoMaterias(false);
      }
    };

    cargarMaterias();
    return () => { vigente = false; };
  }, [esDocente]);

  useEffect(() => {
    if (!consultandoEstudiantes) {
      solicitudEstudiantes.current += 1;
      setEstudiantes([]);
      setTotalPaginas(1);
      setLoading(false);
      return;
    }

    cargarEstudiantes(terminoAplicado, pagina, idAsignaturaConsulta, Boolean(idExamen));
  }, [pagina, terminoAplicado, idAsignaturaConsulta, idExamen, consultandoEstudiantes]);

  const cargarHabilitaciones = useCallback(async (mostrarCarga = true) => {
    const numeroSolicitud = ++solicitudHabilitaciones.current;
    if (!idExamen) {
      setHabilitaciones([]);
      setCargandoHabilitaciones(false);
      return;
    }

    try {
      if (mostrarCarga) setCargandoHabilitaciones(true);
      const respuesta = await api.get('/habilitaciones', {
        params: { id_examen: idExamen, per_page: 1000 },
      });
      if (numeroSolicitud !== solicitudHabilitaciones.current) return;
      setHabilitaciones(obtenerDatos(respuesta));
      await guardarCacheOffline(claveOffline(usuarioActual, 'habilitaciones', idExamen), obtenerDatos(respuesta));
    } catch (error) {
      if (numeroSolicitud !== solicitudHabilitaciones.current) return;
      console.error('Error al obtener habilitaciones:', error);
      const cache = await leerCacheOffline(claveOffline(usuarioActual, 'habilitaciones', idExamen));
      if (cache) { setHabilitaciones(cache); setCargandoHabilitaciones(false); return; }
      if (!mostrarCarga) return;
      setMensaje({
        tipo: 'danger',
        texto: mensajeDeError(error) || 'No se pudieron cargar las habilitaciones del examen.',
      });
    } finally {
      if (numeroSolicitud === solicitudHabilitaciones.current) setCargandoHabilitaciones(false);
    }
  }, [idExamen, usuarioActual?.id_usuario]);

  useEffect(() => {
    cargarHabilitaciones();
    if (!idExamen) return;

    const actualizarAsistencia = () => {
      if (!document.hidden) cargarHabilitaciones(false);
    };
    const intervalo = window.setInterval(actualizarAsistencia, 15000);
    window.addEventListener('focus', actualizarAsistencia);
    return () => {
      solicitudHabilitaciones.current += 1;
      window.clearInterval(intervalo);
      window.removeEventListener('focus', actualizarAsistencia);
    };
  }, [idExamen, cargarHabilitaciones]);

  const habilitacionesPorEstudiante = useMemo(
    () => new Map(habilitaciones.map((habilitacion) => [Number(habilitacion.id_estudiante), habilitacion])),
    [habilitaciones],
  );
  const estudiantesVisibles = useMemo(() => estudiantes.filter((estudiante) => {
    if (filtroEstado === 'TODOS') return true;
    const habilitacion = habilitacionesPorEstudiante.get(Number(estudiante.id_estudiante));
    return estadoVisible(habilitacion) === filtroEstado;
  }), [estudiantes, filtroEstado, habilitacionesPorEstudiante]);
  const idsSeleccionables = useMemo(
    () => estudiantesVisibles
      .filter((estudiante) => !estadoNormalizado(habilitacionesPorEstudiante.get(Number(estudiante.id_estudiante))))
      .map((estudiante) => Number(estudiante.id_estudiante)),
    [estudiantesVisibles, habilitacionesPorEstudiante],
  );
  const requiereFoto = Boolean(examenActual?.requiere_foto);
  const estudiantesSinFotoValida = estudiantesVisibles.filter((estudiante) => (
    String(estudiante.foto?.estado_validacion || '').trim().toLowerCase() !== 'aprobada'
  ));
  const paginaSeleccionada = idsSeleccionables.length > 0 && idsSeleccionables.every((id) => seleccionados.includes(id));

  function cambiarExamen(examen) {
    solicitudEstudiantes.current += 1;
    solicitudHabilitaciones.current += 1;
    setAutorizacion(null);
    setExamenSeleccionado(examen ? { id: examen, idMateria } : null);
    setMostrarDistribucion(false);
    setEstudiantes([]);
    setHabilitaciones([]);
    setLoading(Boolean(examen || idMateria));
    setCargandoHabilitaciones(Boolean(examen));
    setPagina(1);
    setSeleccionados([]);
    setFiltroEstado('TODOS');
    setMensaje(null);
  }

  const alternarEstudiante = (id) => {
    const idNormalizado = Number(id);
    setSeleccionados((actuales) => (
      actuales.includes(idNormalizado)
        ? actuales.filter((seleccionado) => seleccionado !== idNormalizado)
        : [...actuales, idNormalizado]
    ));
  };

  const alternarPagina = () => {
    setSeleccionados((actuales) => (
      paginaSeleccionada
        ? actuales.filter((id) => !idsSeleccionables.includes(id))
        : [...new Set([...actuales, ...idsSeleccionables])]
    ));
  };

  const guardarDecisionLocal = async (idEstudiante, estado, motivo = {}) => {
    await guardarDecisionOffline({
      id_usuario: usuarioActual?.id_usuario,
      id_examen: Number(idExamen),
      id_estudiante: Number(idEstudiante),
      estado,
      motivo_tipo: motivo.tipo || null,
      motivo_detalle: motivo.detalle || null,
    });
    await actualizarPendientes();
  };

  const buscarEstudiantes = (event) => {
    event.preventDefault();
    setPagina(1);
    setSeleccionados([]);
    setTerminoAplicado(buscar);
  };

  const handleImportado = (resultado) => {
    setMensaje({
      tipo: 'success',
      texto: `${resultado.importados} ${resultado.importados === 1 ? 'estudiante importado' : 'estudiantes importados'} correctamente.`,
    });
    if (consultandoEstudiantes) {
      cargarEstudiantes(terminoAplicado, pagina, idAsignaturaConsulta, Boolean(idExamen));
    }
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
    if (!navigator.onLine) {
      try {
        for (const { idEstudiante, habilitacion } of estadosPrevios) {
          if (!habilitacion) {
            await guardarDecisionLocal(idEstudiante, 'HABILITADO');
            setHabilitaciones((actuales) => [...actuales, { id_estudiante: Number(idEstudiante), id_examen: idExamenGuardado, estado: 'HABILITADO', pendiente_sincronizacion: true }]);
          }
        }
        setSeleccionados([]);
        setMensaje({ tipo: 'warning', texto: 'Decisiones guardadas en este navegador. Se enviarán al recuperar la conexión; una inhabilitación posterior tendrá prioridad.' });
      } catch (error) {
        setMensaje({ tipo: 'danger', texto: error.message || 'No se pudo guardar la decisión sin conexión.' });
      } finally {
        setGuardando(false);
      }
      return;
    }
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
        estado_asistencia: datos.estado_asistencia ?? null,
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
    if (!navigator.onLine) {
      try {
        await guardarDecisionLocal(habilitacion.id_estudiante, 'NO_HABILITADO', { tipo, detalle });
        setHabilitaciones((actuales) => actuales.map((actual) => actual.id_habilitacion === habilitacion.id_habilitacion
          ? { ...actual, estado: 'NO_HABILITADO', estado_asistencia: null, motivo_tipo: tipo, motivo_detalle: detalle, motivo: detalle, pendiente_sincronizacion: true }
          : actual));
        setMensaje({ tipo: 'warning', texto: 'Inhabilitación guardada localmente y pendiente de sincronización.' });
        setHabilitacionPorRevocar(null);
      } catch (error) {
        setMensaje({ tipo: 'danger', texto: error.message || 'No se pudo guardar la decisión sin conexión.' });
      } finally {
        setRevocando(null);
      }
      return;
    }
    try {
      if (esDocente) {
        await api.patch(`/habilitaciones/${habilitacion.id_habilitacion}`, {
          estado: 'NO_HABILITADO',
          motivo_tipo: tipo,
          motivo_detalle: detalle,
        });
      } else {
        const { data } = await api.post('/habilitaciones/sincronizar', {
          decisiones: [{
            client_id: crypto.randomUUID(),
            id_examen: Number(habilitacion.id_examen),
            id_estudiante: Number(habilitacion.id_estudiante),
            estado: 'NO_HABILITADO',
            motivo_tipo: tipo,
            motivo_detalle: detalle,
            creada_en: new Date().toISOString(),
          }],
        });
        if (data.resultados?.[0]?.estado !== 'SINCRONIZADO') {
          throw new Error(data.resultados?.[0]?.mensaje || 'No se pudo registrar la inhabilitación.');
        }
      }
      solicitudHabilitaciones.current += 1;
      setHabilitaciones((actuales) => actuales.map((actual) => (
        actual.id_habilitacion === habilitacion.id_habilitacion
          ? { ...actual, estado: 'NO_HABILITADO', estado_asistencia: null, motivo_tipo: tipo, motivo_detalle: detalle, motivo: detalle }
          : actual
      )));
      setMensaje({ tipo: 'success', texto: `Se revocó la habilitación de ${nombre || 'el estudiante'}.` });
      setHabilitacionPorRevocar(null);
      await cargarHabilitaciones(false);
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
        <h2 className="fw-bold mb-1">Estudiantes</h2>
        <p className="text-muted mb-0">Consulte sus estudiantes por materia o gestione sus habilitaciones por examen.</p>
      </div>

      <div className={`alert ${conexionDisponible ? (decisionesPendientes ? 'alert-warning' : 'alert-success') : 'alert-warning'} d-flex align-items-center gap-2`} role="status">
        <i className={`bi ${conexionDisponible ? 'bi-cloud-check' : 'bi-wifi-off'}`} aria-hidden="true" />
        <span>{conexionDisponible ? 'Con conexión' : 'Sin conexión'}{decisionesPendientes ? ` · ${decisionesPendientes} decisión(es) pendientes de sincronizar` : ''}</span>
        {conexionDisponible && decisionesPendientes > 0 && <button type="button" className="btn btn-sm btn-outline-dark ms-auto" onClick={() => sincronizarDecisiones().catch((error) => setMensaje({ tipo: 'danger', texto: error.response?.data?.message || 'No se pudieron sincronizar las decisiones.' }))}>Sincronizar ahora</button>}
      </div>

      {mensaje && (
        <div className={`alert alert-${mensaje.tipo} alert-dismissible fade show`} role="alert">
          {mensaje.texto}
          <button type="button" className="btn-close" aria-label="Cerrar" onClick={() => setMensaje(null)} />
        </div>
      )}

      <div className="card border-0 shadow-sm rounded-3 mb-4">
        <div className="card-body row g-3 align-items-end">
          {esDocente && (
            <div className="col-12 col-md-6 col-xl-3">
              <label htmlFor="materia-estudiantes" className="form-label fw-semibold">Materia</label>
              <select id="materia-estudiantes" className="form-select" value={idMateria}
                disabled={guardando || cargandoMaterias}
                onChange={(event) => cambiarMateria(event.target.value)}>
                <option value="" disabled>{cargandoMaterias ? 'Cargando materias...' : 'Seleccione una materia'}</option>
                {materiasDocente.map((materia) => (
                  <option key={materia.id_asignatura} value={materia.id_asignatura}>
                    {materia.codigo} — {materia.asignatura}
                  </option>
                ))}
              </select>
            </div>
          )}
          <div className="col-12 col-md-6 col-xl-3">
            <label htmlFor="examen" className="form-label fw-semibold">Examen</label>
            <select id="examen" className="form-select" value={idExamen}
              onChange={(event) => cambiarExamen(event.target.value)} disabled={guardando}>
              <option value="">Seleccione un examen</option>
              {examenesVisibles.map((examen) => (
                <option key={examen.id_examen} value={examen.id_examen}>
                  {examen.nombre} — {String(examen.fecha || '').slice(0, 10)}
                </option>
              ))}
            </select>
          </div>
          {idExamen && <div className="col-12 col-md-6 col-xl-3">
            <button
              type="button"
              className="btn btn-primary w-100"
              disabled={!idExamen || seleccionados.length === 0 || guardando || cargandoHabilitaciones}
              onClick={habilitarSeleccionados}
            >
              {guardando ? 'Habilitando...' : `Habilitar seleccionados${seleccionados.length ? ` (${seleccionados.length})` : ''}`}
            </button>
          </div>}
          <div className="col-12 col-md-6 col-xl-3">
            <button
              type="button"
              className="btn btn-outline-primary w-100"
              onClick={() => setMostrarImportar(true)}
              disabled={cargandoMaterias}
            >
              <i className="bi bi-upload me-2" aria-hidden="true" />Importar CSV
            </button>
          </div>
        </div>
      </div>

      <div className="card border-0 shadow-sm rounded-3">
        <div className="card-header bg-white border-0 px-4 pt-4">
          <div className="d-flex flex-wrap justify-content-between gap-3 align-items-center">
            <div>
              <h5 className="fw-bold mb-1">{idExamen ? 'Estudiantes del examen' : 'Estudiantes por materia'}</h5>
              {idExamen && <p className="text-muted small mb-0">Marque estudiantes pendientes para habilitarlos.</p>}
            </div>
            <div className="d-flex flex-wrap gap-2">
              {esDocente && idExamen && (
                <button type="button" className="btn btn-outline-primary" disabled={guardando}
                  onClick={() => setMostrarDistribucion(true)}>
                  Distribuir por apellido
                </button>
              )}
              {idExamen && <select
                className="form-select"
                aria-label="Filtrar por estado de habilitación"
                value={filtroEstado}
                onChange={(event) => {
                  setFiltroEstado(event.target.value);
                  setSeleccionados([]);
                }}
              >
                <option value="TODOS">Todos los estados</option>
                {Object.entries(estadosExamen).map(([valor, { etiqueta }]) => (
                  <option key={valor} value={valor}>{etiqueta}</option>
                ))}
              </select>}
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
        </div>

        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  {idExamen && <th className="ps-4" style={{ width: '48px' }}>
                    <input
                      className="form-check-input"
                      type="checkbox"
                      checked={paginaSeleccionada}
                      onChange={alternarPagina}
                      disabled={loading || cargandoHabilitaciones || idsSeleccionables.length === 0}
                      aria-label="Seleccionar todos los estudiantes de esta página"
                    />
                  </th>}
                  <th>Código</th>
                  <th>CI</th>
                  <th>Fotografía</th>
                  <th>Nombre completo</th>
                  <th>Correo</th>
                  {idExamen && <th>Aula asignada</th>}
                  <th>Estado</th>
                  {idExamen && <><th>Motivo</th><th className="text-end pe-4">Acciones</th></>}
                </tr>
              </thead>
              <tbody>
                {loading ? (
                  <tr><td colSpan={columnas} className="text-center py-5">Cargando estudiantes...</td></tr>
                ) : !consultandoEstudiantes ? (
                  <tr><td colSpan={columnas} className="text-center py-5 text-muted">Seleccione una materia o un examen para consultar sus estudiantes.</td></tr>
                ) : estudiantesVisibles.length === 0 ? (
                  <tr><td colSpan={columnas} className="text-center py-5 text-muted">{idExamen
                    ? 'No se encontraron estudiantes con este estado.'
                    : 'No se encontraron estudiantes para esta materia.'}</td></tr>
                ) : estudiantesVisibles.map((estudiante) => (
                  (() => {
                    const habilitacion = habilitacionesPorEstudiante.get(Number(estudiante.id_estudiante));
                    const estado = estadoNormalizado(habilitacion);
                    const asistencia = estadoVisible(habilitacion);
                    const distintivo = estadosExamen[asistencia] || { etiqueta: asistencia, clase: 'secondary' };
                    const inhabilitado = asistencia === 'NO_HABILITADO';
                    const puedeGestionar = esDocente || Boolean(habilitacion?.id_asignacion_ambiente);
                    const puedeInhabilitar = puedeGestionar && estado === 'HABILITADO' && asistencia !== 'EXPULSADO';
                    const pendiente = !habilitacion;
                    const foto = estudiante.foto || habilitacion?.estudiante?.foto;
                    const estadoFoto = String(foto?.estado_validacion || '').trim().toLowerCase();
                    const fotoNoValida = estadoFoto !== 'aprobada';
                    const aula = habilitacion?.asignacion_ambiente?.ambiente;
                    return <tr key={estudiante.id_estudiante}>
                    {idExamen && <td className="ps-4">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        checked={seleccionados.includes(Number(estudiante.id_estudiante))}
                        onChange={() => alternarEstudiante(estudiante.id_estudiante)}
                        disabled={!pendiente || guardando || cargandoHabilitaciones}
                        aria-label={`Seleccionar a ${estudiante.nombre} ${estudiante.apellido}`}
                      />
                    </td>}
                    <td className="fw-semibold text-primary">{estudiante.codigo_universitario}</td>
                    <td>{estudiante.ci}</td>
                    <td>
                      {estadoFoto === 'aprobada' ? (
                        <span className="badge text-bg-success">Válida</span>
                      ) : foto ? (
                        <span className={`badge ${requiereFoto ? 'text-bg-danger' : 'text-bg-warning'}`}>
                          {requiereFoto && fotoNoValida ? 'Requerida: no válida' : 'No válida'}
                        </span>
                      ) : (
                        requiereFoto ? (
                          <span className="badge text-bg-danger">Requerida: sin foto</span>
                        ) : (
                          <span className="text-muted">Sin fotografía</span>
                        )
                      )}
                    </td>
                    <td>{estudiante.nombre} {estudiante.apellido}</td>
                    <td className="text-muted">{estudiante.correo || '-'}</td>
                    {idExamen && <td>{aula?.nombre || aula?.nombre_ambiente || aula?.codigo || 'Sin aula asignada'}</td>}
                    <td>
                      {!idExamen ? (estudiante.estado || '—') : (
                        <span className={`badge text-bg-${distintivo.clase}`}>{distintivo.etiqueta}</span>
                      )}
                    </td>
                    {idExamen && <><td>
                      {inhabilitado && (
                        <span className="text-muted small">{habilitacion.motivo_detalle || habilitacion.motivo || habilitacion.motivo_tipo || '—'}</span>
                      )}
                    </td>
                    <td className="text-end pe-4">
                      {inhabilitado && puedeGestionar && (
                        <>
                          <button type="button" className="btn btn-sm btn-outline-danger" onClick={() => setEstudianteMotivo({ estudiante, habilitacion })}>
                            Ver motivo
                          </button>
                          {esDocente && (
                            <button type="button" className="btn btn-sm btn-outline-primary ms-2"
                              onClick={() => setAutorizacion({ ...habilitacion, estudiante })}>
                              Autorizar excepción
                            </button>
                          )}
                        </>
                      )}
                      {puedeInhabilitar && (
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger"
                          disabled={revocando !== null}
                          onClick={() => setHabilitacionPorRevocar(habilitacion)}
                        >
                          {revocando === habilitacion.id_habilitacion ? 'Revocando...' : 'Inhabilitar'}
                        </button>
                      )}
                    </td></>}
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

      {requiereFoto && estudiantesSinFotoValida.length > 0 && (
        <div className="alert alert-warning d-flex align-items-start gap-2 mt-4" role="alert">
          <i className="bi bi-camera-fill mt-1" aria-hidden="true" />
          <div>
            <strong>Fotografía requerida para este examen.</strong>{' '}
            {estudiantesSinFotoValida.length} {estudiantesSinFotoValida.length === 1 ? 'estudiante visible no tiene' : 'estudiantes visibles no tienen'} una fotografía aprobada.
          </div>
        </div>
      )}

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
      <ImportarEstudiantesModal
        mostrar={mostrarImportar}
        onCerrar={() => setMostrarImportar(false)}
        onImportado={handleImportado}
        esDocente={esDocente}
        materias={materiasDocente}
        cargandoMaterias={cargandoMaterias}
      />
      {mostrarDistribucion && idExamen && (
        <DistribuirAulasModal
          key={idExamen}
          idExamen={idExamen}
          onCerrar={() => setMostrarDistribucion(false)}
          onGuardado={({ asignados }) => {
            setMostrarDistribucion(false);
            setMensaje({ tipo: 'success', texto: `Distribución guardada. Estudiantes asignados: ${asignados}.` });
            cargarHabilitaciones();
          }}
        />
      )}
    </div>
  );
}
