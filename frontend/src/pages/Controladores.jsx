import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import { getRol, ROLES } from '../utils/auth';
import ControladoresExamenModal from '../components/examenes/ControladoresExamenModal';
import ReenviarConfirmacion from '../components/ReenviarConfirmacion';

const FORMULARIO_VACIO = {
  nombre: '', apellido: '', correo: '', username: '', password: '',
  id_examen: '', id_asignacion_ambiente: '', asignaciones_pendientes: [],
};

function formatearFechaExamen(fecha) {
  const partes = /^(\d{4})-(\d{2})-(\d{2})(?:T|$)/.exec(fecha || '');
  return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : '—';
}

async function cargarTodosLosExamenes(ruta = '/examenes', parametros = {}) {
  const examenes = [];
  let pagina = 1;
  let ultimaPagina = 1;

  do {
    const { data } = await api.get(ruta, { params: { ...parametros, per_page: 100, page: pagina } });
    examenes.push(...(data.data || []));
    ultimaPagina = Math.max(1, Number(data.last_page) || pagina);
    pagina += 1;
  } while (pagina <= ultimaPagina);

  return examenes;
}

async function cargarExamenesDocente() {
  const { data } = await api.get('/docente/mis-materias');
  const idAsignaturas = [...new Set((data.materias || [])
    .map((materia) => Number(materia.id_asignatura))
    .filter((id) => Number.isInteger(id) && id > 0))];
  const resultados = await Promise.all(idAsignaturas.map((id_asignatura) => (
    cargarTodosLosExamenes('/examenes', { id_asignatura })
  )));

  return [...new Map(resultados.flat().map((examen) => [Number(examen.id_examen), examen])).values()];
}
export default function Controladores() {
  const esAdministrador = getRol() === ROLES.ADMINISTRADOR;
  const [personal, setPersonal] = useState([]);
  const [examenes, setExamenes] = useState([]);
  const [examenSeleccionado, setExamenSeleccionado] = useState(null);
  const [edicionAsignacion, setEdicionAsignacion] = useState(null);
  const [formulario, setFormulario] = useState(FORMULARIO_VACIO);
  const [editando, setEditando] = useState(null);
  const [mostrarFormulario, setMostrarFormulario] = useState(false);
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const formularioRef = useRef(null);

  useEffect(() => {
    if (!mostrarFormulario) return undefined;

    const frame = window.requestAnimationFrame(() => {
      formularioRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      formularioRef.current?.querySelector('input')?.focus({ preventScroll: true });
    });

    return () => window.cancelAnimationFrame(frame);
  }, [mostrarFormulario, editando]);

  const cargarPersonal = useCallback(async () => {
    const { data } = await api.get('/controladores');
    setPersonal(data.data || []);
  }, []);

  useEffect(() => {
    let vigente = true;
    const cargar = async () => {
      setCargando(true);
      setError('');
      try {
        if (esAdministrador) {
          const todosLosExamenes = await cargarTodosLosExamenes('/controladores/examenes');
          if (vigente) setExamenes(todosLosExamenes);
        } else {
          const [personalActual, examenesDocente] = await Promise.all([
            api.get('/controladores'),
            cargarExamenesDocente(),
          ]);
          if (vigente) {
            setPersonal(personalActual.data.data || []);
            setExamenes(examenesDocente);
          }
        }
      } catch (err) {
        if (vigente) setError(err.response?.data?.message || 'No se pudo cargar el personal de control.');
      } finally {
        if (vigente) setCargando(false);
      }
    };
    cargar();
    return () => { vigente = false; };
  }, [cargarPersonal, esAdministrador]);

  const limpiarFormulario = () => {
    setEditando(null);
    setEdicionAsignacion(null);
    setFormulario(FORMULARIO_VACIO);
    setMostrarFormulario(false);
  };

  const comenzarEdicion = (usuario) => {
    setEditando(usuario.id_usuario);
    setEdicionAsignacion(null);
    setFormulario({
      nombre: usuario.nombre || '',
      apellido: usuario.apellido || '',
      correo: usuario.correo || '',
      username: usuario.username || '',
      estado: usuario.estado || 'ACTIVO',
      password: '',
      id_examen: '',
      id_asignacion_ambiente: '',
      asignaciones_pendientes: [],
    });
    setMostrarFormulario(true);
    setError('');
  };

  const agregarAsignacionPendiente = () => {
    if (!formulario.id_examen || !formulario.id_asignacion_ambiente) return;

    const examen = examenes.find((item) => Number(item.id_examen) === Number(formulario.id_examen));
    const aula = examen?.asignaciones_ambiente?.find((item) => (
      Number(item.id_asignacion_ambiente) === Number(formulario.id_asignacion_ambiente)
    ));
    if (!examen || !aula) return;

    const controladorActual = personal.find((usuario) => Number(usuario.id_usuario) === Number(editando));
    const yaAsignado = (controladorActual?.asignaciones_controlador || []).some((asignacion) => (
      Number(asignacion.id_examen) === Number(examen.id_examen)
    ));
    const yaEnLista = formulario.asignaciones_pendientes.some((asignacion) => (
      Number(asignacion.id_examen) === Number(examen.id_examen)
    ));
    if (yaAsignado || yaEnLista) {
      setError('Este controlador ya tiene una asignación para ese examen.');
      return;
    }

    setError('');
    setFormulario((actual) => ({
      ...actual,
      id_examen: '',
      id_asignacion_ambiente: '',
      asignaciones_pendientes: [...actual.asignaciones_pendientes, {
        id_examen: Number(examen.id_examen),
        id_asignacion_ambiente: Number(aula.id_asignacion_ambiente),
        nombre_examen: examen.nombre,
        nombre_asignatura: examen.asignatura?.nombre || 'Asignatura',
        nombre_aula: aula.ambiente?.nombre || 'Aula',
        codigo_aula: aula.ambiente?.codigo || `#${aula.id_ambiente}`,
      }],
    }));
  };

  const guardar = async (event) => {
    event.preventDefault();
    const asignacionesPendientes = [...formulario.asignaciones_pendientes];
    if (formulario.id_examen && formulario.id_asignacion_ambiente) {
      const examenSeleccionado = examenes.find((item) => Number(item.id_examen) === Number(formulario.id_examen));
      const aulaSeleccionada = examenSeleccionado?.asignaciones_ambiente?.find((item) => (
        Number(item.id_asignacion_ambiente) === Number(formulario.id_asignacion_ambiente)
      ));
      const controladorActual = personal.find((usuario) => Number(usuario.id_usuario) === Number(editando));
      const yaAsignado = (controladorActual?.asignaciones_controlador || []).some((asignacion) => (
        Number(asignacion.id_examen) === Number(formulario.id_examen)
      ));
      const yaEnLista = asignacionesPendientes.some((asignacion) => (
        Number(asignacion.id_examen) === Number(formulario.id_examen)
      ));

      if (examenSeleccionado && aulaSeleccionada && !yaAsignado && !yaEnLista) {
        asignacionesPendientes.push({
          id_examen: Number(examenSeleccionado.id_examen),
          id_asignacion_ambiente: Number(aulaSeleccionada.id_asignacion_ambiente),
          nombre_examen: examenSeleccionado.nombre,
          nombre_asignatura: examenSeleccionado.asignatura?.nombre || 'Asignatura',
          nombre_aula: aulaSeleccionada.ambiente?.nombre || 'Aula',
          codigo_aula: aulaSeleccionada.ambiente?.codigo || `#${aulaSeleccionada.id_ambiente}`,
        });
      }
    }

    setGuardando(true);
    setError('');
    setMensaje('');
    const datosControlador = { ...formulario };
    delete datosControlador.asignaciones_pendientes;
    delete datosControlador.id_examen;
    delete datosControlador.id_asignacion_ambiente;
    let controladorGuardado = null;
    let asignacionesRestantes = [];
    let asignacionesCompletadas = 0;

    try {
      if (editando) {
        const { data } = await api.patch(`/docente/controladores/${editando}`, datosControlador);
        controladorGuardado = data.usuario;
        setPersonal((actual) => actual.map((usuario) => (
          usuario.id_usuario === editando ? { ...usuario, ...data.usuario } : usuario
        )));
      } else {
        const { data } = await api.post('/docente/controladores', datosControlador);
        controladorGuardado = data.usuario;
        setPersonal((actual) => [...actual, data.usuario]);
      }

      const controladorActual = personal.find((usuario) => Number(usuario.id_usuario) === Number(controladorGuardado.id_usuario));
      const asignacionesExistentes = controladorActual?.asignaciones_controlador
        || controladorGuardado?.asignaciones_controlador
        || [];
      const paresExistentes = new Set(asignacionesExistentes.map((asignacion) => (
        `${asignacion.id_examen}:${asignacion.id_asignacion_ambiente}`
      )));

      for (let indice = 0; indice < asignacionesPendientes.length; indice += 1) {
        const asignacion = asignacionesPendientes[indice];
        const clave = `${asignacion.id_examen}:${asignacion.id_asignacion_ambiente}`;
        if (paresExistentes.has(clave)) {
          asignacionesCompletadas += 1;
          continue;
        }

        try {
          const { data } = await api.post(`/examenes/${asignacion.id_examen}/controladores`, {
            id_usuario: Number(controladorGuardado.id_usuario),
            id_asignacion_ambiente: Number(asignacion.id_asignacion_ambiente),
          });
          paresExistentes.add(clave);
          asignacionesCompletadas += 1;
          setPersonal((actual) => actual.map((usuario) => (
            Number(usuario.id_usuario) === Number(controladorGuardado.id_usuario)
              ? {
                ...usuario,
                asignaciones_controlador: [...(usuario.asignaciones_controlador || []), data.asignacion],
                asignaciones_controlador_count: (usuario.asignaciones_controlador_count || 0) + 1,
              }
              : usuario
          )));
        } catch (err) {
          asignacionesRestantes = asignacionesPendientes.slice(indice);
          throw err;
        }
      }

      const mensajeBase = editando ? 'Datos del controlador actualizados.' : 'Controlador creado.';
      setMensaje(asignacionesCompletadas > 0
        ? `${mensajeBase} Se asignaron ${asignacionesCompletadas} examen(es).`
        : mensajeBase);
      limpiarFormulario();
    } catch (err) {
      if (controladorGuardado) {
        if (!editando) setEditando(controladorGuardado.id_usuario);
        setFormulario((actual) => ({
          ...actual,
          password: '',
          estado: actual.estado || 'ACTIVO',
          id_examen: '',
          id_asignacion_ambiente: '',
          asignaciones_pendientes: asignacionesRestantes,
        }));
        const detalle = err.response?.data?.message || 'No se pudo asignar el examen.';
        setError(`La cuenta se guardó. Se asignaron ${asignacionesCompletadas} de ${asignacionesPendientes.length} exámenes; revisa las asignaciones pendientes. ${detalle}`);
      } else {
        setError(err.response?.data?.message || 'No se pudo guardar el controlador.');
      }
    } finally {
      setGuardando(false);
    }
  };

  const cambiarEstado = async (usuario) => {
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      const { data } = await api.patch(`/docente/controladores/${usuario.id_usuario}`, {
        nombre: usuario.nombre,
        apellido: usuario.apellido,
        correo: usuario.correo,
        username: usuario.username,
        estado: usuario.estado === 'ACTIVO' ? 'REVOCADO' : 'ACTIVO',
      });
      setPersonal((actual) => actual.map((item) => (
        item.id_usuario === usuario.id_usuario ? { ...item, ...data.usuario } : item
      )));
      setMensaje(usuario.estado === 'ACTIVO' ? 'Acceso del controlador desactivado.' : 'Acceso del controlador activado.');
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo cambiar el estado del controlador.');
    } finally {
      setGuardando(false);
    }
  };

  const retirar = async (usuario) => {
    if (!window.confirm(`¿Retirar a ${usuario.nombre} ${usuario.apellido} de tu personal de control?`)) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.delete(`/docente/controladores/${usuario.id_usuario}`);
      await cargarPersonal();
      setMensaje('Controlador retirado de tu personal.');
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo retirar el controlador.');
    } finally {
      setGuardando(false);
    }
  };

  const guardarCambioAsignacion = async () => {
    if (!edicionAsignacion) return;
    const actual = (controladorEditando?.asignaciones_controlador || []).find((asignacion) => (
      Number(asignacion.id_controlador_examen) === Number(edicionAsignacion.id_controlador_examen)
    ));
    if (!actual || Number(actual.id_asignacion_ambiente) === Number(edicionAsignacion.id_asignacion_ambiente)) {
      setEdicionAsignacion(null);
      return;
    }

    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.patch(`/examenes/${actual.id_examen}/controladores/${actual.id_controlador_examen}`, {
        id_usuario: Number(controladorEditando.id_usuario),
        id_asignacion_ambiente: Number(edicionAsignacion.id_asignacion_ambiente),
      });
      await cargarPersonal();
      setEdicionAsignacion(null);
      setMensaje('Aula de la asignación actualizada.');
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo actualizar el aula de la asignación.');
    } finally {
      setGuardando(false);
    }
  };

  const quitarAsignacion = async (asignacion) => {
    const nombreExamen = asignacion.examen?.nombre || `el examen #${asignacion.id_examen}`;
    const nombreControlador = `${controladorEditando?.nombre || ''} ${controladorEditando?.apellido || ''}`.trim();
    if (!window.confirm(`¿Quitar a ${nombreControlador} de ${nombreExamen}? La cuenta del controlador seguirá activa.`)) return;

    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.delete(`/examenes/${asignacion.id_examen}/controladores/${asignacion.id_controlador_examen}`);
      setPersonal((actual) => actual.map((usuario) => (
        Number(usuario.id_usuario) === Number(controladorEditando.id_usuario)
          ? {
            ...usuario,
            asignaciones_controlador: (usuario.asignaciones_controlador || []).filter((item) => (
              Number(item.id_controlador_examen) !== Number(asignacion.id_controlador_examen)
            )),
            asignaciones_controlador_count: Math.max(0, (usuario.asignaciones_controlador_count || 0) - 1),
          }
          : usuario
      )));
      setEdicionAsignacion(null);
      setMensaje('Asignación quitada del examen.');
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo quitar la asignación.');
    } finally {
      setGuardando(false);
    }
  };

  const controladorEditando = personal.find((usuario) => Number(usuario.id_usuario) === Number(editando));

  return <div className="container-fluid py-4">
    <div className="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
      <div>
        <h2 className="fw-bold mb-1">Personal de control de ingreso</h2>
        <p className="text-muted mb-0">{esAdministrador
          ? 'Consulta las asignaciones de control en todos los exámenes y gestiona el personal global.'
          : 'Administra el personal bajo tu responsabilidad y asígnalo a tus exámenes.'}</p>
      </div>
      {esAdministrador ? (
        <Link className="btn btn-outline-primary" to="/usuarios">Gestionar cuentas</Link>
      ) : (
        <button type="button" className="btn btn-primary" onClick={() => { limpiarFormulario(); setMostrarFormulario(true); }}>
          <i className="bi bi-person-plus me-2" />Nuevo controlador
        </button>
      )}
    </div>

    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    {mensaje && <div className="alert alert-success" role="status">{mensaje}</div>}

    {!esAdministrador && mostrarFormulario && <form ref={formularioRef} style={{ scrollMarginTop: '1rem' }} className="card border-0 shadow-sm mb-4" onSubmit={guardar}>
      <div className="card-header bg-white fw-semibold">{editando ? 'Editar controlador' : 'Registrar personal de confianza'}</div>
      <div className="card-body row g-3">
        {[
          ['nombre', 'Nombre'], ['apellido', 'Apellido'], ['correo', 'Correo electrónico'], ['username', 'Usuario'],
        ].map(([campo, label]) => <div className="col-12 col-md-6 col-xl-3" key={campo}>
          <label className="form-label" htmlFor={`controlador-${campo}`}>{label}</label>
          <input id={`controlador-${campo}`} className="form-control" type={campo === 'correo' ? 'email' : 'text'} required value={formulario[campo] || ''}
            onChange={(event) => setFormulario((actual) => ({ ...actual, [campo]: event.target.value }))} />
        </div>)}
        {editando && <div className="col-12 col-md-6 col-xl-3">
          <label className="form-label" htmlFor="controlador-estado">Estado de la cuenta</label>
          <select id="controlador-estado" className="form-select" value={formulario.estado} onChange={(event) => setFormulario((actual) => ({ ...actual, estado: event.target.value }))}>
            <option value="ACTIVO">Activo</option><option value="REVOCADO">Desactivado</option>
          </select>
        </div>}
        {!editando && <div className="col-12 col-md-6">
          <label className="form-label" htmlFor="controlador-examen">Exámenes del controlador</label>
          <select
            id="controlador-examen"
            className="form-select"
            value={formulario.id_examen}
            onChange={(event) => setFormulario((actual) => ({
              ...actual,
              id_examen: event.target.value,
              id_asignacion_ambiente: '',
            }))}
            disabled={guardando}
          >
            <option value="">No asignar examen ahora</option>
            {examenes.filter((examen) => (examen.asignaciones_ambiente || []).length > 0).map((examen) => {
              const yaAsignado = (controladorEditando?.asignaciones_controlador || []).some((asignacion) => (
                Number(asignacion.id_examen) === Number(examen.id_examen)
              ));
              const yaEnLista = formulario.asignaciones_pendientes.some((asignacion) => (
                Number(asignacion.id_examen) === Number(examen.id_examen)
              ));
              return <option key={examen.id_examen} value={examen.id_examen} disabled={yaAsignado || yaEnLista}>
                {examen.nombre} · {examen.asignatura?.nombre || 'Asignatura'} · {formatearFechaExamen(examen.fecha)}
                {yaAsignado ? ' · Ya asignado' : yaEnLista ? ' · Añadido' : ''}
              </option>;
            })}
          </select>
          <div className="form-text">Selecciona examen y aula y pulsa “Añadir”. Guardar también incluye la selección actual.</div>
        </div>}
        {editando && (personal.find((usuario) => Number(usuario.id_usuario) === Number(editando))?.asignaciones_controlador || []).length > 0 && (
          <div className="col-12">
            <div className="fw-semibold mb-2">Asignaciones actuales</div>
            <ul className="list-group">
              {controladorEditando.asignaciones_controlador.map((asignacion) => {
                const enEdicion = Number(edicionAsignacion?.id_controlador_examen) === Number(asignacion.id_controlador_examen);
                const examen = examenes.find((item) => Number(item.id_examen) === Number(asignacion.id_examen));
                const aulas = examen?.asignaciones_ambiente || [];
                return <li className="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-3" key={asignacion.id_controlador_examen}>
                  <div>
                    <div className="fw-semibold">{asignacion.examen?.nombre || `Examen #${asignacion.id_examen}`}</div>
                    <div className="small text-muted">
                      {enEdicion ? 'Selecciona el aula para esta asignación.' : `Aula: ${asignacion.asignacion_ambiente?.ambiente?.nombre || 'Aula'}`}
                    </div>
                  </div>
                  {enEdicion ? (
                    <div className="d-flex flex-wrap gap-2 align-items-center">
                      <select
                        className="form-select form-select-sm"
                        aria-label={`Aula para ${asignacion.examen?.nombre || 'el examen'}`}
                        value={edicionAsignacion.id_asignacion_ambiente}
                        onChange={(event) => setEdicionAsignacion((actual) => ({ ...actual, id_asignacion_ambiente: event.target.value }))}
                        disabled={guardando}
                      >
                        {aulas.map((aula) => (
                          <option key={aula.id_asignacion_ambiente} value={aula.id_asignacion_ambiente}>
                            {aula.ambiente?.nombre || 'Aula'} · {aula.ambiente?.codigo || `#${aula.id_ambiente}`}
                          </option>
                        ))}
                      </select>
                      <button type="button" className="btn btn-sm btn-primary" onClick={guardarCambioAsignacion} disabled={guardando || aulas.length === 0}>
                        Guardar aula
                      </button>
                      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setEdicionAsignacion(null)} disabled={guardando}>
                        Cancelar
                      </button>
                    </div>
                  ) : (
                    <div className="d-flex gap-2">
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-primary"
                        disabled={guardando}
                        onClick={() => setEdicionAsignacion({
                          id_controlador_examen: asignacion.id_controlador_examen,
                          id_asignacion_ambiente: String(asignacion.id_asignacion_ambiente),
                        })}
                      >
                        Editar aula
                      </button>
                      <button type="button" className="btn btn-sm btn-outline-danger" disabled={guardando} onClick={() => quitarAsignacion(asignacion)}>
                        Quitar asignación
                      </button>
                    </div>
                  )}
                </li>;
              })}
            </ul>
          </div>
        )}
        {!editando && formulario.id_examen && (() => {
          const examen = examenes.find((item) => Number(item.id_examen) === Number(formulario.id_examen));
          const asignaciones = examen?.asignaciones_ambiente || [];
          return <div className="col-12 col-md-6">
            <label className="form-label" htmlFor="controlador-aula">Aula donde trabajará</label>
            <div className="input-group">
              <select
                id="controlador-aula"
                className="form-select"
                value={formulario.id_asignacion_ambiente}
                onChange={(event) => setFormulario((actual) => ({ ...actual, id_asignacion_ambiente: event.target.value }))}
                disabled={guardando || asignaciones.length === 0}
                required
              >
                <option value="">{asignaciones.length ? 'Seleccione un aula' : 'El examen no tiene aulas asignadas'}</option>
                {asignaciones.map((asignacion) => (
                  <option key={asignacion.id_asignacion_ambiente} value={asignacion.id_asignacion_ambiente}>
                    {asignacion.ambiente?.nombre || 'Aula'} · {asignacion.ambiente?.codigo || `#${asignacion.id_ambiente}`}
                  </option>
                ))}
              </select>
              <button
                type="button"
                className="btn btn-outline-primary"
                onClick={agregarAsignacionPendiente}
                disabled={guardando || !formulario.id_asignacion_ambiente}
                title="Añadir otro examen al controlador"
              >
                <i className="bi bi-plus-lg me-1" />Añadir
              </button>
            </div>
          </div>;
        })()}
        {formulario.asignaciones_pendientes.length > 0 && (
          <div className="col-12">
            <h6 className="fw-semibold mb-2">Exámenes seleccionados</h6>
            <ul className="list-group">
              {formulario.asignaciones_pendientes.map((asignacion, indice) => (
                <li className="list-group-item d-flex justify-content-between align-items-center gap-3" key={`${asignacion.id_examen}:${asignacion.id_asignacion_ambiente}`}>
                  <span>
                    {asignacion.nombre_examen} · {asignacion.nombre_asignatura} · {asignacion.nombre_aula} ({asignacion.codigo_aula})
                  </span>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-danger"
                    aria-label={`Quitar ${asignacion.nombre_examen}`}
                    disabled={guardando}
                    onClick={() => setFormulario((actual) => ({
                      ...actual,
                      asignaciones_pendientes: actual.asignaciones_pendientes.filter((_, itemIndice) => itemIndice !== indice),
                    }))}
                  >
                    Quitar
                  </button>
                </li>
              ))}
            </ul>
          </div>
        )}
        {!editando && <div className="col-12 col-md-6">
          <label className="form-label" htmlFor="controlador-password">Contraseña inicial</label>
          <input id="controlador-password" className="form-control" type="password" minLength={8} required autoComplete="new-password" value={formulario.password}
            onChange={(event) => setFormulario((actual) => ({ ...actual, password: event.target.value }))} />
          <div className="form-text">Debe tener al menos 8 caracteres, con letras y números.</div>
        </div>}
      </div>
      {!editando && <div className="px-3 pb-2 small text-muted">La contraseña inicial se establece al crear la cuenta. El rol queda limitado a Control de ingreso.</div>}
      <div className="card-footer bg-white d-flex justify-content-end gap-2">
        <button type="button" className="btn btn-outline-secondary" onClick={limpiarFormulario} disabled={guardando}>Cancelar</button>
        <button type="submit" className="btn btn-primary" disabled={guardando || Boolean(edicionAsignacion)}>{guardando ? 'Guardando…' : editando ? 'Guardar cambios' : 'Crear controlador'}</button>
      </div>
    </form>}

    {esAdministrador ? (
      <div className="card border-0 shadow-sm"><div className="table-responsive">
        <table className="table table-hover align-middle mb-0"><thead className="table-light"><tr><th>Examen</th><th>Asignatura</th><th>Fecha</th><th>Hora</th><th>Estado</th><th className="text-end">Acciones</th></tr></thead><tbody>
          {cargando ? <tr><td colSpan={6} className="text-center py-4">Cargando exámenes…</td></tr>
            : examenes.map((examen) => <tr key={examen.id_examen}>
              <td className="fw-semibold">{examen.nombre}</td><td>{examen.asignatura?.nombre || '—'}</td><td>{formatearFechaExamen(examen.fecha)}</td><td>{String(examen.hora_inicio || '').slice(0, 5)}</td><td>{examen.estado}</td>
              <td className="text-end"><button type="button" className="btn btn-sm btn-outline-primary" onClick={() => setExamenSeleccionado(examen)}>Ver / gestionar asignaciones</button></td>
            </tr>)}
          {!cargando && examenes.length === 0 && <tr><td colSpan={6} className="text-center text-muted py-4">No hay exámenes registrados.</td></tr>}
        </tbody></table>
      </div></div>
    ) : (
      <div className="card border-0 shadow-sm"><div className="table-responsive">
        <table className="table table-hover align-middle mb-0"><thead className="table-light"><tr><th>Controlador</th><th>Correo</th><th>Usuario</th><th>Asignaciones</th><th>Estado</th><th className="text-end">Acciones</th></tr></thead><tbody>
          {cargando ? <tr><td colSpan={6} className="text-center py-4">Cargando personal…</td></tr>
            : personal.map((usuario) => <tr key={usuario.id_usuario}>
              <td>{usuario.nombre} {usuario.apellido}</td><td>{usuario.correo}</td><td>{usuario.username}</td><td>{usuario.asignaciones_controlador_count || 0}</td>
              <td><span className={`badge ${usuario.estado === 'ACTIVO' ? 'text-bg-success' : 'text-bg-secondary'}`}>{usuario.estado}</span></td>
              <td className="text-end"><div className="d-flex flex-wrap align-items-center justify-content-end gap-2">
                <button type="button" className="btn btn-sm btn-outline-primary" disabled={guardando} onClick={() => comenzarEdicion(usuario)}>Editar</button>
                {usuario.estado === 'ACTIVO' && <ReenviarConfirmacion idUsuario={usuario.id_usuario} onExito={setMensaje} onError={setError} />}
                <button type="button" className="btn btn-sm btn-outline-secondary" disabled={guardando} onClick={() => cambiarEstado(usuario)}>{usuario.estado === 'ACTIVO' ? 'Desactivar' : 'Activar'}</button>
                <button type="button" className="btn btn-sm btn-outline-danger" disabled={guardando} onClick={() => retirar(usuario)}>Retirar</button>
              </div></td>
            </tr>)}
          {!cargando && personal.length === 0 && <tr><td colSpan={6} className="text-center text-muted py-4">Aún no tienes personal de control registrado.</td></tr>}
        </tbody></table>
      </div></div>
    )}

    <div className="small text-muted mt-3">El administrador tiene acceso global. El docente solo administra sus controladores y exámenes autorizados; la API valida cada operación.</div>
    <ControladoresExamenModal isOpen={Boolean(examenSeleccionado)} examen={examenSeleccionado} onClose={() => setExamenSeleccionado(null)} />
  </div>;
}
