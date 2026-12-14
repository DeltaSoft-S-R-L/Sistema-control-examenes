import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';

const fechaLocal = (valor) => valor ? new Date(valor).toLocaleString('es-BO', { dateStyle: 'medium', timeStyle: 'medium' }) : '—';
const titulo = (valor) => String(valor || '').replaceAll('_', ' ').toLowerCase().replace(/\b\p{L}/gu, (letra) => letra.toUpperCase());

export default function AdminLogConsole() {
  const [filtros, setFiltros] = useState({ buscar: '', accion: '', entidad: '', desde: '', hasta: '' });
  const [consulta, setConsulta] = useState(filtros);
  const [pagina, setPagina] = useState(1);
  const [registros, setRegistros] = useState([]);
  const [meta, setMeta] = useState(null);
  const [resumen, setResumen] = useState({ total_hoy: 0 });
  const [catalogos, setCatalogos] = useState({ acciones: [], entidades: [] });
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');

  const cargar = useCallback(async () => {
    setCargando(true);
    setError('');
    try {
      const params = Object.fromEntries(Object.entries(consulta).filter(([, valor]) => valor));
      const { data } = await api.get('/admin/audit-logs', { params: { ...params, page: pagina, per_page: 25 } });
      const paginacion = data.data;
      setRegistros(paginacion.data || []);
      setMeta({ current_page: paginacion.current_page, last_page: paginacion.last_page, total: paginacion.total });
      setResumen(data.resumen || { total_hoy: 0 });
      setCatalogos(data.filtros || { acciones: [], entidades: [] });
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo cargar la bitácora administrativa.');
    } finally {
      setCargando(false);
    }
  }, [consulta, pagina]);

  useEffect(() => { cargar(); }, [cargar]);

  const aplicarFiltros = (event) => {
    event.preventDefault();
    setPagina(1);
    setConsulta(filtros);
  };

  const limpiarFiltros = () => {
    const vacios = { buscar: '', accion: '', entidad: '', desde: '', hasta: '' };
    setFiltros(vacios);
    setConsulta(vacios);
    setPagina(1);
  };

  return (
    <main className="container-fluid py-4">
      <header className="d-flex align-items-center gap-3 mb-4">
        <div className="rounded-3 bg-primary bg-opacity-10 text-primary p-3"><i className="bi bi-shield-lock fs-3" /></div>
        <div><div className="text-uppercase small fw-bold text-primary">Administración · Seguridad</div><h1 className="h3 fw-bold mb-1">Consola de auditoría</h1><p className="text-muted mb-0">Registro cronológico de operaciones y cambios realizados en el sistema.</p></div>
      </header>

      <section className="row g-3 mb-4" aria-label="Resumen de auditoría">
        <div className="col-12 col-md-4"><div className="card border-0 shadow-sm h-100"><div className="card-body d-flex align-items-center gap-3"><span className="rounded-circle bg-primary bg-opacity-10 text-primary p-3"><i className="bi bi-calendar-check fs-5" /></span><div><div className="small text-muted">Operaciones registradas hoy</div><div className="fs-4 fw-bold">{resumen.total_hoy}</div></div></div></div></div>
        <div className="col-12 col-md-8"><div className="card border-0 shadow-sm h-100"><div className="card-body d-flex align-items-center gap-3"><span className="rounded-circle bg-success bg-opacity-10 text-success p-3"><i className="bi bi-journal-check fs-5" /></span><div><div className="small text-muted">Resultados de la consulta</div><div className="fs-5 fw-semibold">{meta?.total ?? '—'} eventos en la bitácora</div></div></div></div></div>
      </section>

      <form className="card border-0 shadow-sm mb-4" onSubmit={aplicarFiltros}>
        <div className="card-body">
          <div className="row g-3 align-items-end">
            <div className="col-12 col-xl-4"><label className="form-label" htmlFor="audit-search">Buscar usuario, acción o referencia</label><input id="audit-search" className="form-control" value={filtros.buscar} onChange={(event) => setFiltros({ ...filtros, buscar: event.target.value })} placeholder="Nombre, correo, entidad o ID" /></div>
            <div className="col-12 col-md-6 col-xl-2"><label className="form-label" htmlFor="audit-action">Operación</label><select id="audit-action" className="form-select" value={filtros.accion} onChange={(event) => setFiltros({ ...filtros, accion: event.target.value })}><option value="">Todas</option>{catalogos.acciones.map((accion) => <option key={accion} value={accion}>{titulo(accion)}</option>)}</select></div>
            <div className="col-12 col-md-6 col-xl-2"><label className="form-label" htmlFor="audit-entity">Entidad</label><select id="audit-entity" className="form-select" value={filtros.entidad} onChange={(event) => setFiltros({ ...filtros, entidad: event.target.value })}><option value="">Todas</option>{catalogos.entidades.map((entidad) => <option key={entidad} value={entidad}>{titulo(entidad)}</option>)}</select></div>
            <div className="col-6 col-xl-1"><label className="form-label" htmlFor="audit-from">Desde</label><input id="audit-from" type="date" className="form-control" value={filtros.desde} onChange={(event) => setFiltros({ ...filtros, desde: event.target.value })} /></div>
            <div className="col-6 col-xl-1"><label className="form-label" htmlFor="audit-to">Hasta</label><input id="audit-to" type="date" className="form-control" value={filtros.hasta} onChange={(event) => setFiltros({ ...filtros, hasta: event.target.value })} /></div>
            <div className="col-8 col-xl-1"><button className="btn btn-primary w-100" disabled={cargando}><i className="bi bi-search me-1" />Filtrar</button></div>
            <div className="col-4 col-xl-1"><button type="button" className="btn btn-outline-secondary w-100" onClick={limpiarFiltros} aria-label="Limpiar filtros"><i className="bi bi-arrow-counterclockwise" /></button></div>
          </div>
        </div>
      </form>

      {error && <div className="alert alert-danger" role="alert">{error}</div>}
      <section className="card border-0 shadow-sm" aria-labelledby="audit-log-title">
        <div className="card-header bg-white py-3 d-flex justify-content-between align-items-center"><div><h2 id="audit-log-title" className="h5 fw-bold mb-1">Actividad del sistema</h2><div className="small text-muted">Identidad del actor y momento exacto de cada evento</div></div><span className="badge text-bg-light border">{meta?.total ?? 0} eventos</span></div>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0">
            <thead className="table-light"><tr><th>Fecha y hora</th><th>Usuario</th><th>Operación</th><th>Entidad</th><th>Referencia</th><th>Detalle del cambio</th></tr></thead>
            <tbody>
              {cargando ? <tr><td colSpan={6} className="text-center py-5"><span className="spinner-border spinner-border-sm me-2" />Cargando actividad…</td></tr>
                : registros.length === 0 ? <tr><td colSpan={6} className="text-center text-muted py-5">No hay eventos que coincidan con los filtros.</td></tr>
                  : registros.map((registro) => <tr key={registro.id_audit_log}>
                    <td className="text-nowrap">{fechaLocal(registro.fecha_hora)}</td>
                    <td><div className="fw-semibold">{[registro.usuario?.nombre, registro.usuario?.apellido].filter(Boolean).join(' ') || 'Usuario eliminado'}</div><div className="small text-muted">{registro.usuario?.username || registro.usuario?.correo || 'Sin cuenta asociada'}</div></td>
                    <td><span className="badge text-bg-primary bg-opacity-10 text-primary border border-primary-subtle">{titulo(registro.accion)}</span></td>
                    <td>{titulo(registro.entidad)}</td><td className="font-monospace small">{registro.id_registro || '—'}</td>
                    <td><details><summary className="text-primary" role="button">Ver detalles</summary><pre className="small bg-light border rounded p-2 mt-2 mb-0" style={{ maxWidth: 520, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{JSON.stringify(registro.informacion || {}, null, 2)}</pre></details></td>
                  </tr>)}
            </tbody>
          </table>
        </div>
        {meta?.last_page > 1 && <div className="card-footer bg-white d-flex justify-content-between align-items-center"><button className="btn btn-outline-secondary btn-sm" disabled={pagina <= 1 || cargando} onClick={() => setPagina((actual) => actual - 1)}>Anterior</button><span className="small text-muted">Página {pagina} de {meta.last_page}</span><button className="btn btn-outline-secondary btn-sm" disabled={pagina >= meta.last_page || cargando} onClick={() => setPagina((actual) => actual + 1)}>Siguiente</button></div>}
      </section>
    </main>
  );
}
