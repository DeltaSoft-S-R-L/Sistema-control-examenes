import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../services/api';
import FormularioDecision from '../components/FormularioDecision';
import { ROLES, tieneRol } from '../utils/auth';

const tipos = [
  ['CAMBIO_AMBIENTE', 'Cambio de ambiente'],
  ['INGRESO_CONDICIONAL', 'Ingreso condicional'],
  ['IDENTIFICACION', 'Problema de identificación'],
  ['OTRO', 'Otra situación'],
];

export function RutaIncidencias() {
  const [params] = useSearchParams();
  const idMateria = tieneRol(ROLES.DOCENTE) ? params.get('id_asignatura') : null;
  return <Incidencias key={idMateria} idMateria={idMateria} />;
}

export default function Incidencias({ idMateria }) {
  const [examenes, setExamenes] = useState([]);
  const [incidencias, setIncidencias] = useState([]);
  const [examenFiltro, setExamenFiltro] = useState('');
  const [buscar, setBuscar] = useState('');
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const [pendientes, setPendientes] = useState(false);
  const [pagina, setPagina] = useState(1);
  const [ultimaPagina, setUltimaPagina] = useState(1);
  const [porResolver, setPorResolver] = useState(null);
  const esDocente = tieneRol(ROLES.DOCENTE);
  const esControlIngreso = tieneRol(ROLES.CONTROL_INGRESO);
  const [form, setForm] = useState({ id_examen: '', id_estudiante: '', id_asignacion_ambiente: '', tipo: '', descripcion: '', autorizado_por: '' });
  const examenActual = examenes.find((examen) => String(examen.id_examen) === form.id_examen);
  const ambientesExamen = examenActual?.asignaciones_ambiente || [];

  const cargar = useCallback(async () => {
    setCargando(true); setError('');
    try {
      const params = { page: pagina };
      if (examenFiltro) params.id_examen = examenFiltro;
      if (pendientes) params.pendientes = 1;
      if (buscar.trim()) params.buscar = buscar.trim();
      const { data } = await api.get('/incidencias', { params });
      setIncidencias(data.data || []);
      setUltimaPagina(data.last_page || 1);
      if (pagina > (data.last_page || 1)) setPagina(data.last_page || 1);
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudieron cargar las incidencias.');
    } finally { setCargando(false); }
  }, [examenFiltro, buscar, pendientes, pagina]);

  useEffect(() => {
    const params = { per_page: 100 };
    if (idMateria) params.id_asignatura = idMateria;
    api.get('/examenes', { params })
      .then(({ data }) => setExamenes(data.data || data || []))
      .catch(() => setError('No se pudieron cargar los exámenes.'));
  }, [idMateria]);
  useEffect(() => { cargar(); }, [cargar]);

  const enviar = async (event) => {
    event.preventDefault(); setGuardando(true); setError(''); setMensaje('');
    try {
      const cambioAmbiente = form.tipo === 'CAMBIO_AMBIENTE';
      await api.post(cambioAmbiente ? '/incidencias/cambio-ambiente' : '/incidencias', {
        ...form,
        id_estudiante: form.id_estudiante ? form.id_estudiante.trim() : null,
        id_examen: Number(form.id_examen),
        id_asignacion_ambiente: form.id_asignacion_ambiente ? Number(form.id_asignacion_ambiente) : null,
        descripcion: form.descripcion.trim(),
        autorizado_por: form.autorizado_por.trim() || null,
      });
      setForm({ id_examen: '', id_estudiante: '', id_asignacion_ambiente: '', tipo: '', descripcion: '', autorizado_por: '' });
      setMensaje(cambioAmbiente ? 'El ambiente fue actualizado y el cambio quedó registrado.' : 'La incidencia quedó registrada.');
      await cargar();
    } catch (err) {
      const respData = err.response?.data;
      const errorMsg = respData?.errors
        ? Object.values(respData.errors).flat().join(' ')
        : (respData?.message || 'No se pudo guardar la incidencia. Revise los datos y sus permisos.');
      setError(errorMsg);
    } finally { setGuardando(false); }
  };

  return <div className="container-fluid py-4">
    <div className="mb-4"><h2 className="fw-bold mb-1">Incidencias</h2><p className="text-muted mb-0">Registro de novedades del examen y consulta de eventos reportados.</p></div>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}{mensaje && <div className="alert alert-success" role="status">{mensaje}</div>}
    <form className="card border-0 shadow-sm mb-4" onSubmit={enviar}><div className="card-header bg-white fw-semibold">Registrar novedad</div><div className="card-body row g-3">
      <div className="col-12 col-md-6"><label className="form-label" htmlFor="inc-examen">Examen *</label><select id="inc-examen" className="form-select" required value={form.id_examen} onChange={(e) => setForm({ ...form, id_examen: e.target.value, id_asignacion_ambiente: '' })}><option value="">Seleccione un examen</option>{examenes.map((e) => <option key={e.id_examen} value={e.id_examen}>{e.nombre} · {e.fecha}</option>)}</select></div>
      <div className="col-12 col-md-3"><label className="form-label" htmlFor="inc-tipo">Tipo *</label><select id="inc-tipo" className="form-select" required value={form.tipo} onChange={(e) => setForm({ ...form, tipo: e.target.value, autorizado_por: e.target.value === 'INGRESO_CONDICIONAL' ? form.autorizado_por : '' })}><option value="">Seleccione</option>{tipos.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></div>
      {form.tipo === 'CAMBIO_AMBIENTE' && <>
        <div className="col-12 col-md-4"><label className="form-label" htmlFor="inc-estudiante">Estudiante (CI, SIS o ID) *</label><input id="inc-estudiante" className="form-control" type="text" placeholder="Ej. 8787999 o 31121999" required value={form.id_estudiante} onChange={(e) => setForm({ ...form, id_estudiante: e.target.value })} /></div>
        <div className="col-12 col-md-8"><label className="form-label" htmlFor="inc-ambiente">Nuevo ambiente *</label><select id="inc-ambiente" className="form-select" required value={form.id_asignacion_ambiente} onChange={(e) => setForm({ ...form, id_asignacion_ambiente: e.target.value })}><option value="">Seleccione un ambiente del examen</option>{ambientesExamen.map((asignacion) => <option key={asignacion.id_asignacion_ambiente} value={asignacion.id_asignacion_ambiente}>{asignacion.ambiente?.nombre || 'Ambiente'} · {asignacion.ambiente?.codigo || `#${asignacion.id_ambiente}`}</option>)}</select></div>
      </>}
      {form.tipo !== 'CAMBIO_AMBIENTE' && esControlIngreso && <div className="col-12 col-md-6"><label className="form-label" htmlFor="inc-ambiente-control">Ambiente asignado *</label><select id="inc-ambiente-control" className="form-select" required value={form.id_asignacion_ambiente} onChange={(e) => setForm({ ...form, id_asignacion_ambiente: e.target.value })}><option value="">Seleccione un ambiente asignado</option>{ambientesExamen.map((asignacion) => <option key={asignacion.id_asignacion_ambiente} value={asignacion.id_asignacion_ambiente}>{asignacion.ambiente?.nombre || 'Ambiente'} · {asignacion.ambiente?.codigo || `#${asignacion.id_ambiente}`}</option>)}</select></div>}
      {form.tipo !== 'CAMBIO_AMBIENTE' && <div className="col-12 col-md-3"><label className="form-label" htmlFor="inc-estudiante-opcional">Estudiante (CI, SIS o ID){form.tipo === 'INGRESO_CONDICIONAL' ? ' *' : ' - opcional'}</label><input id="inc-estudiante-opcional" className="form-control" type="text" placeholder="Ej. 8787999 o 31121999" required={form.tipo === 'INGRESO_CONDICIONAL'} value={form.id_estudiante} onChange={(e) => setForm({ ...form, id_estudiante: e.target.value })} /></div>}
      {form.tipo === 'INGRESO_CONDICIONAL' && <div className="col-12 col-md-6"><label className="form-label" htmlFor="inc-autorizado-por">Autoridad que autorizó *</label><input id="inc-autorizado-por" className="form-control" maxLength="200" required value={form.autorizado_por} onChange={(e) => setForm({ ...form, autorizado_por: e.target.value })} placeholder="Nombre y cargo de quien autorizó" /></div>}
      <div className="col-12"><label className="form-label" htmlFor="inc-descripcion">{form.tipo === 'INGRESO_CONDICIONAL' ? 'Motivo de la autorización *' : 'Motivo y respaldo / autoridad que autorizó *'}</label><textarea id="inc-descripcion" className="form-control" rows="3" maxLength="2000" required value={form.descripcion} onChange={(e) => setForm({ ...form, descripcion: e.target.value })} placeholder="Describa lo ocurrido y la autorización recibida, si corresponde." /></div>
      <div className="col-12 d-flex justify-content-end"><button className="btn btn-primary" disabled={guardando}>{guardando ? 'Guardando…' : 'Registrar incidencia'}</button></div>
    </div></form>
    <section className="card border-0 shadow-sm"><div className="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2"><h3 className="h5 fw-semibold mb-0">Eventos registrados</h3><div className="d-flex gap-2"><select className="form-select form-select-sm" aria-label="Filtrar por examen" value={examenFiltro} onChange={(event) => { setExamenFiltro(event.target.value); setPagina(1); }}><option value="">Todos los exámenes</option>{examenes.map((e) => <option key={e.id_examen} value={e.id_examen}>{e.nombre}</option>)}</select><input className="form-control form-control-sm" aria-label="Buscar incidencias" placeholder="Buscar detalle o estudiante" value={buscar} onChange={(event) => { setBuscar(event.target.value); setPagina(1); }} /></div></div>
      {esDocente && <label className="form-check mx-3 my-2"><input className="form-check-input" type="checkbox" checked={pendientes} onChange={(event) => { setPendientes(event.target.checked); setPagina(1); }} />Solo conflictos pendientes</label>}
      {porResolver && <FormularioDecision key={porResolver.id_incidencia} titulo="Resolver conflicto" detalle={porResolver.descripcion} campo="resolucion" etiqueta="Resolución" limite={2000} ruta={`/incidencias/${porResolver.id_incidencia}/resolucion`} onClose={() => setPorResolver(null)} onSaved={() => { setPorResolver(null); setMensaje('La resolución quedó registrada.'); cargar(); }} />}
      <div className="table-responsive"><table className="table table-hover align-middle mb-0"><thead className="table-light"><tr><th>Fecha y hora</th><th>Examen</th><th>Estudiante</th><th>Tipo</th><th>Descripción</th><th>Autorizado por</th><th>Registrado por</th><th>Resolución</th></tr></thead><tbody>
        {incidencias.map((i) => <tr key={i.id_incidencia}><td>{i.fecha_hora ? new Date(i.fecha_hora).toLocaleString('es-BO') : '—'}</td><td>{i.examen?.nombre || `#${i.id_examen}`}</td><td>{i.estudiante ? `${i.estudiante.apellido || ''} ${i.estudiante.nombre || ''}`.trim() : '—'}</td><td>{i.tipo}</td><td className="text-break">{i.descripcion}</td><td>{i.autorizado_por || '—'}</td><td>{[i.usuario?.nombre, i.usuario?.apellido].filter(Boolean).join(' ') || '—'}</td><td className="text-break">{i.resuelto_at ? <>{i.resolucion}<small className="d-block text-muted">{new Date(i.resuelto_at).toLocaleString('es-BO')}</small></> : esDocente && i.id_estudiante ? <button type="button" className="btn btn-sm btn-outline-primary" onClick={() => setPorResolver(i)}>Resolver</button> : i.id_estudiante ? 'Pendiente' : '—'}</td></tr>)}
        {!cargando && incidencias.length === 0 && <tr><td colSpan="8" className="text-center text-muted py-4">No hay incidencias para los filtros seleccionados.</td></tr>}
        {cargando && <tr><td colSpan="8" className="text-center py-4">Cargando…</td></tr>}
      </tbody></table></div>
      {ultimaPagina > 1 && <nav className="card-footer d-flex align-items-center gap-3" aria-label="Páginas de incidencias"><button type="button" className="btn btn-sm btn-outline-secondary" disabled={cargando || pagina <= 1} onClick={() => setPagina(pagina - 1)}>Anterior</button><span>Página {pagina} de {ultimaPagina}</span><button type="button" className="btn btn-sm btn-outline-secondary" disabled={cargando || pagina >= ultimaPagina} onClick={() => setPagina(pagina + 1)}>Siguiente</button></nav>}
    </section>
  </div>;
}
