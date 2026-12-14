import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import { getRol, ROLES } from '../utils/auth';
import ControladoresExamenModal from '../components/examenes/ControladoresExamenModal';
import ReenviarConfirmacion from '../components/ReenviarConfirmacion';

const FORMULARIO_VACIO = {
  nombre: '', apellido: '', correo: '', username: '', password: '',
};

function formatearFechaExamen(fecha) {
  const partes = /^(\d{4})-(\d{2})-(\d{2})(?:T|$)/.exec(fecha || '');
  return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : '—';
}

async function cargarTodosLosExamenes(ruta = '/examenes') {
  const examenes = [];
  let pagina = 1;
  let ultimaPagina = 1;

  do {
    const { data } = await api.get(ruta, { params: { per_page: 100, page: pagina } });
    examenes.push(...(data.data || []));
    ultimaPagina = Math.max(1, Number(data.last_page) || pagina);
    pagina += 1;
  } while (pagina <= ultimaPagina);

  return examenes;
}

export default function Controladores() {
  const esAdministrador = getRol() === ROLES.ADMINISTRADOR;
  const [personal, setPersonal] = useState([]);
  const [examenes, setExamenes] = useState([]);
  const [examenSeleccionado, setExamenSeleccionado] = useState(null);
  const [formulario, setFormulario] = useState(FORMULARIO_VACIO);
  const [editando, setEditando] = useState(null);
  const [mostrarFormulario, setMostrarFormulario] = useState(false);
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');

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
          await cargarPersonal();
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
    setFormulario(FORMULARIO_VACIO);
    setMostrarFormulario(false);
  };

  const comenzarEdicion = (usuario) => {
    setEditando(usuario.id_usuario);
    setFormulario({
      nombre: usuario.nombre || '',
      apellido: usuario.apellido || '',
      correo: usuario.correo || '',
      username: usuario.username || '',
      estado: usuario.estado || 'ACTIVO',
      password: '',
    });
    setMostrarFormulario(true);
    setError('');
  };

  const guardar = async (event) => {
    event.preventDefault();
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      if (editando) {
        const { data } = await api.patch(`/docente/controladores/${editando}`, formulario);
        setPersonal((actual) => actual.map((usuario) => (
          usuario.id_usuario === editando ? { ...usuario, ...data.usuario } : usuario
        )));
        setMensaje('Datos del controlador actualizados.');
      } else {
        const { data } = await api.post('/docente/controladores', formulario);
        await cargarPersonal();
        setMensaje(data.message || 'Controlador creado.');
      }
      limpiarFormulario();
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo guardar el controlador.');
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

    {!esAdministrador && mostrarFormulario && <form className="card border-0 shadow-sm mb-4" onSubmit={guardar}>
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
          <label className="form-label" htmlFor="controlador-password">Contraseña inicial</label>
          <input id="controlador-password" className="form-control" type="password" minLength={8} required autoComplete="new-password" value={formulario.password}
            onChange={(event) => setFormulario((actual) => ({ ...actual, password: event.target.value }))} />
          <div className="form-text">Debe tener al menos 8 caracteres, con letras y números.</div>
        </div>}
      </div>
      {!editando && <div className="px-3 pb-2 small text-muted">La contraseña inicial se establece al crear la cuenta. El rol queda limitado a Control de ingreso.</div>}
      <div className="card-footer bg-white d-flex justify-content-end gap-2">
        <button type="button" className="btn btn-outline-secondary" onClick={limpiarFormulario} disabled={guardando}>Cancelar</button>
        <button type="submit" className="btn btn-primary" disabled={guardando}>{guardando ? 'Guardando…' : editando ? 'Guardar cambios' : 'Crear controlador'}</button>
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
