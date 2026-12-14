import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../services/api';
import { ROLES, tieneRol } from '../utils/auth';
import './Reportes.css';

const categorias = [
  ['examenes', 'Exámenes'],
  ['asistencia', 'Asistencia'],
  ['ingresos', 'Ingresos y rechazos'],
  ['incidencias', 'Incidencias'],
  ['excepciones', 'Autorizaciones excepcionales'],
];

const tiposIngreso = [
  ['EN_SALA', 'En sala'],
  ['EXPULSADO', 'Expulsado'],
  ['RECHAZADO', 'Intento rechazado'],
  ['AUSENTE', 'Ausente'],
];

const tiposIncidencia = [
  ['CAMBIO_AMBIENTE', 'Cambio de ambiente'],
  ['INGRESO_CONDICIONAL', 'Ingreso condicional'],
  ['IDENTIFICACION', 'Problema de identificación'],
  ['INTENTO_COPIA', 'Intento de copia'],
  ['SUPLANTACION_IDENTIDAD', 'Suplantación de identidad'],
  ['USO_DISPOSITIVO_NO_AUTORIZADO', 'Dispositivo no autorizado'],
  ['CONDUCTA_INAPROPIADA', 'Conducta inapropiada'],
  ['OTRO', 'Otro'],
];

const columnas = {
  examenes: [
    ['nombre', 'Examen'], ['fecha', 'Fecha'], ['asignatura.nombre', 'Asignatura'],
    ['habilitados', 'Estudiantes'], ['incidencias', 'Incidencias'], ['excepciones', 'Excepciones'],
  ],
  asistencia: [
    ['codigo_universitario', 'Código SIS'], ['ci', 'C.I.'], ['apellido', 'Apellidos'], ['nombre', 'Nombres'],
    ['examen', 'Examen'], ['asistencia', 'Estado'], ['fecha_hora_ingreso', 'Hora de ingreso'], ['ambiente', 'Ambiente'],
  ],
  ingresos: [
    ['fecha_hora', 'Fecha y hora'], ['examen', 'Examen'], ['codigo_universitario', 'Código SIS'], ['ci', 'C.I.'],
    ['estudiante_apellido', 'Apellidos'], ['estudiante_nombre', 'Nombres'], ['tipo_ingreso', 'Tipo'],
    ['descripcion', 'Detalle'], ['operador', 'Registrado por'], ['ambiente', 'Ambiente'],
  ],
  incidencias: [
    ['fecha_hora', 'Fecha y hora'], ['examen', 'Examen'], ['codigo_universitario', 'Código SIS'], ['ci', 'C.I.'],
    ['estudiante_apellido', 'Apellidos'], ['estudiante_nombre', 'Nombres'], ['tipo', 'Tipo'],
    ['descripcion', 'Motivo / respaldo'], ['autorizado_por', 'Autorizado por'], ['operador', 'Registrado por'],
  ],
  excepciones: [
    ['fecha_hora', 'Fecha y hora'], ['examen', 'Examen'], ['codigo_universitario', 'Código SIS'], ['ci', 'C.I.'],
    ['estudiante_apellido', 'Apellidos'], ['estudiante_nombre', 'Nombres'], ['autorizado_por', 'Autoridad que autorizó'],
    ['descripcion', 'Motivo'], ['operador', 'Registrado por'],
  ],
};

function valorCampo(row, key) {
  if (key === 'operador') return [row.operador_nombre, row.operador_apellido].filter(Boolean).join(' ') || '—';
  return key.split('.').reduce((value, part) => value?.[part], row) ?? '—';
}

function csvCell(value) {
  const text = value == null ? '' : String(value);
  return `"${text.replaceAll('"', '""')}"`;
}

function formatearCelda(value, key) {
  if (value == null || value === '') return '—';
  if (key === 'fecha_hora_ingreso' || key === 'fecha_hora') return new Date(value).toLocaleString('es-BO');
  return value;
}

function claveFila(row, index) {
  return row.id_registro || row.id_habilitacion || row.id_examen || `${row.id_estudiante || 'fila'}-${index}`;
}

export default function Reportes() {
  const [paramsUrl] = useSearchParams();
  const idMateria = tieneRol(ROLES.DOCENTE) ? paramsUrl.get('id_asignatura') : null;
  const [examenes, setExamenes] = useState([]);
  const [filtros, setFiltros] = useState({ categoria: 'asistencia', id_examen: '', fecha_desde: '', fecha_hasta: '', buscar_estudiante: '', tipo: '', tipo_ingreso: '' });
  const [reporte, setReporte] = useState(null);
  const [paramsReporte, setParamsReporte] = useState(null);
  const [cargandoLista, setCargandoLista] = useState(true);
  const [cargando, setCargando] = useState(false);
  const [seguimiento, setSeguimiento] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let vigente = true;
    setCargandoLista(true);
    setExamenes([]);
    setFiltros((actuales) => ({ ...actuales, id_examen: '' }));
    setReporte(null);
    setSeguimiento(false);
    api.get('/reportes/examenes', idMateria ? { params: { id_asignatura: idMateria } } : undefined)
      .then(({ data }) => { if (vigente) setExamenes(Array.isArray(data) ? data : []); })
      .catch(() => { if (vigente) setError('No se pudieron cargar los exámenes disponibles.'); })
      .finally(() => { if (vigente) setCargandoLista(false); });
    return () => { vigente = false; };
  }, [idMateria]);

  const consultar = async (params) => {
    setCargando(true);
    setError('');
    try {
      const { data } = await api.get('/reportes/general', { params });
      setReporte(data);
      setParamsReporte(params);
      setSeguimiento(true);
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo generar el reporte.');
      setSeguimiento(false);
    } finally {
      setCargando(false);
    }
  };

  useEffect(() => {
    if (!seguimiento || !paramsReporte) return undefined;
    const timer = window.setInterval(() => {
      api.get('/reportes/general', { params: paramsReporte })
        .then(({ data }) => setReporte(data))
        .catch(() => setError('No se pudo actualizar el reporte automáticamente.'));
    }, 15000);
    return () => window.clearInterval(timer);
  }, [paramsReporte, seguimiento]);

  const cambiarFiltro = (nombre, valor) => {
    setFiltros((actuales) => ({ ...actuales, [nombre]: valor }));
    setReporte(null);
    setSeguimiento(false);
  };

  const cargarReporte = async (event) => {
    event.preventDefault();
    const params = { categoria: filtros.categoria, per_page: 500, page: 1 };
    if (idMateria) params.id_asignatura = idMateria;
    for (const campo of ['id_examen', 'fecha_desde', 'fecha_hasta', 'buscar_estudiante', 'tipo', 'tipo_ingreso']) {
      if (filtros[campo]) params[campo] = filtros[campo].trim?.() || filtros[campo];
    }
    await consultar(params);
  };

  const irPagina = (page) => consultar({ ...paramsReporte, page });

  const descargarCsv = () => {
    if (!reporte) return;
    const defs = columnas[filtros.categoria];
    const lines = [defs.map(([, label]) => csvCell(label)).join(';'), ...(reporte.data || []).map((row) => defs.map(([key]) => csvCell(valorCampo(row, key))).join(';'))];
    const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `reporte-${filtros.categoria}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  };

  const defs = columnas[filtros.categoria];
  const filtroPorTipo = filtros.categoria === 'ingresos' || filtros.categoria === 'asistencia';
  const mostrarTipo = filtros.categoria === 'incidencias';

  return <div className="container-fluid py-4 report-print-area report-page">
    <div className="report-page-header mb-4">
      <div className="report-heading-icon"><i className="bi bi-bar-chart-line" /></div>
      <div><span className="report-eyebrow">ANÁLISIS ACADÉMICO</span><h2 className="fw-bold mb-1">Reportes generales</h2><p className="text-muted mb-0">Consulta ingresos, asistencia, incidencias y autorizaciones con filtros combinables.</p></div>
    </div>
    <form className="card border-0 shadow-sm mb-4 report-filters" onSubmit={cargarReporte}>
      <div className="card-body">
        <div className="report-filter-heading"><i className="bi bi-sliders2" /><div><h3>Criterios del reporte</h3><p>Combina los filtros para delimitar los registros que necesitas consultar.</p></div></div>
        <div className="row g-3 align-items-end">
        <div className="col-12 col-lg-3"><label className="form-label" htmlFor="reporte-categoria">Reporte</label>
          <select id="reporte-categoria" className="form-select" value={filtros.categoria} onChange={(e) => cambiarFiltro('categoria', e.target.value)}>
            {categorias.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <div className="col-12 col-lg-3"><label className="form-label" htmlFor="reporte-examen">Examen</label>
          <select id="reporte-examen" className="form-select" value={filtros.id_examen} onChange={(e) => cambiarFiltro('id_examen', e.target.value)} disabled={cargandoLista}>
            <option value="">Todos los exámenes</option>
            {examenes.map((examen) => <option key={examen.id_examen} value={examen.id_examen}>{examen.nombre} · {examen.fecha}</option>)}
          </select>
        </div>
        <div className="col-12 col-md-6 col-lg-3"><label className="form-label" htmlFor="reporte-estudiante">Estudiante</label>
          <input id="reporte-estudiante" className="form-control" value={filtros.buscar_estudiante} onChange={(e) => cambiarFiltro('buscar_estudiante', e.target.value)} placeholder="Nombre, C.I. o código SIS" />
        </div>
        {(filtroPorTipo || mostrarTipo) && <div className="col-12 col-md-6 col-lg-3"><label className="form-label" htmlFor="reporte-tipo">{filtroPorTipo ? 'Tipo de ingreso' : 'Tipo de incidencia'}</label>
          <select id="reporte-tipo" className="form-select" value={filtroPorTipo ? filtros.tipo_ingreso : filtros.tipo} onChange={(e) => cambiarFiltro(filtroPorTipo ? 'tipo_ingreso' : 'tipo', e.target.value)}>
            <option value="">Todos</option>
            {(filtroPorTipo ? tiposIngreso : tiposIncidencia).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>}
        <div className="col-6 col-lg-2"><label className="form-label" htmlFor="reporte-fecha-desde">Fecha desde</label><input id="reporte-fecha-desde" className="form-control" type="date" value={filtros.fecha_desde} onChange={(e) => cambiarFiltro('fecha_desde', e.target.value)} /></div>
        <div className="col-6 col-lg-2"><label className="form-label" htmlFor="reporte-fecha-hasta">Fecha hasta</label><input id="reporte-fecha-hasta" className="form-control" type="date" value={filtros.fecha_hasta} onChange={(e) => cambiarFiltro('fecha_hasta', e.target.value)} /></div>
        <div className="col-12 col-lg-3 report-submit-action"><button className="btn btn-primary w-100" disabled={cargando}>{cargando ? 'Generando…' : 'Generar reporte'}</button></div>
        </div>
        <div className="report-filter-hint"><i className="bi bi-info-circle" />Las fechas se aplican al examen en asistencia y a la fecha del evento en ingresos e incidencias.</div>
      </div>
    </form>
    {error && <div className="alert alert-danger report-error" role="alert">{error}</div>}
    {reporte && <section aria-live="polite">
      <div className="report-results-header mb-3">
        <div><span className="report-eyebrow">RESULTADOS</span><h3 className="h5 fw-bold mb-1">{categorias.find(([value]) => value === filtros.categoria)?.[1]}</h3><span className="report-result-count">{reporte.resumen?.total_registros ?? 0} registros encontrados</span><span className="d-block small text-success report-live-status"><i className="bi bi-arrow-repeat me-1" />Actualización automática cada 15 segundos</span></div>
        <div className="d-flex gap-2 report-actions"><button className="btn btn-outline-success" onClick={descargarCsv}><i className="bi bi-filetype-csv me-1" />Descargar CSV</button><button className="btn btn-outline-secondary" onClick={() => window.print()}><i className="bi bi-printer me-1" />Imprimir / PDF</button></div>
      </div>
      <div className="card border-0 shadow-sm"><div className="table-responsive report-table-wrapper"><table className={`table table-hover align-middle mb-0 report-table report-table--${filtros.categoria}`}><thead className="table-light"><tr>{defs.map(([, label]) => <th key={label}>{label}</th>)}</tr></thead><tbody>
        {(reporte.data || []).map((row, index) => <tr key={claveFila(row, index)}>{defs.map(([key]) => <td key={key}>{formatearCelda(valorCampo(row, key), key)}</td>)}</tr>)}
        {!reporte.data?.length && <tr><td className="text-center text-muted py-4" colSpan={defs.length}>No hay registros para los filtros seleccionados.</td></tr>}
      </tbody></table></div>
      {reporte.meta?.last_page > 1 && <div className="card-footer bg-white d-flex justify-content-between align-items-center report-pagination"><button className="btn btn-outline-secondary btn-sm" disabled={reporte.meta.current_page <= 1 || cargando} onClick={() => irPagina(reporte.meta.current_page - 1)}>Anterior</button><span className="small text-muted">Página {reporte.meta.current_page} de {reporte.meta.last_page}</span><button className="btn btn-outline-secondary btn-sm" disabled={reporte.meta.current_page >= reporte.meta.last_page || cargando} onClick={() => irPagina(reporte.meta.current_page + 1)}>Siguiente</button></div>}
      </div>
    </section>}
  </div>;
}
