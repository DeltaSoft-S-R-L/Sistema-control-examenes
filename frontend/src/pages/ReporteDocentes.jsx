import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import api from '../services/api';
import './Reportes.css';

function textoCsv(value) {
  return `"${String(value ?? '').replaceAll('"', '""')}"`;
}

function parametrosIniciales(searchParams) {
  return {
    id_facultad: searchParams.get('id_facultad') || '',
    id_carrera: searchParams.get('id_carrera') || '',
    id_asignatura: searchParams.get('id_asignatura') || '',
    buscar: searchParams.get('buscar') || '',
  };
}

export default function ReporteDocentes() {
  const [searchParams] = useSearchParams();
  const [filtros, setFiltros] = useState(() => parametrosIniciales(searchParams));
  const [facultades, setFacultades] = useState([]);
  const [carreras, setCarreras] = useState([]);
  const [asignaturas, setAsignaturas] = useState([]);
  const [reporte, setReporte] = useState(null);
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let activa = true;
    api.get('/facultades')
      .then(({ data }) => {
        if (activa) setFacultades(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (activa) setError('No se pudieron cargar las facultades.');
      });
    return () => { activa = false; };
  }, []);

  useEffect(() => {
    if (!filtros.id_facultad) {
      setCarreras([]);
      return undefined;
    }

    let activa = true;
    api.get('/carreras', { params: { id_facultad: filtros.id_facultad } })
      .then(({ data }) => {
        if (activa) setCarreras(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (activa) setCarreras([]);
      });
    return () => { activa = false; };
  }, [filtros.id_facultad]);

  useEffect(() => {
    if (!filtros.id_carrera) {
      setAsignaturas([]);
      return undefined;
    }

    let activa = true;
    api.get('/asignaturas', { params: { id_carrera: filtros.id_carrera } })
      .then(({ data }) => {
        if (activa) setAsignaturas(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (activa) setAsignaturas([]);
      });
    return () => { activa = false; };
  }, [filtros.id_carrera]);

  const cambiarFiltro = (campo, valor) => {
    setFiltros((actuales) => {
      const nuevos = { ...actuales, [campo]: valor };
      if (campo === 'id_facultad') {
        nuevos.id_carrera = '';
        nuevos.id_asignatura = '';
      }
      if (campo === 'id_carrera') nuevos.id_asignatura = '';
      return nuevos;
    });
    setReporte(null);
    setError('');
  };

  const generarReporte = async (event) => {
    event.preventDefault();
    setCargando(true);
    setError('');
    const params = Object.fromEntries(
      Object.entries(filtros).filter(([, valor]) => valor !== ''),
    );

    try {
      const { data } = await api.get('/reportes/docentes', { params });
      setReporte(data);
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo generar el reporte de docentes.');
      setReporte(null);
    } finally {
      setCargando(false);
    }
  };

  const descargarCsv = () => {
    if (!reporte) return;
    const encabezados = ['Nombre completo', 'Carrera', 'Asignaturas asignadas', 'Correo electrónico', 'Estado'];
    const filas = (reporte.data || []).map((docente) => [
      docente.nombre_completo,
      docente.carrera,
      (docente.asignaturas || []).join(' | '),
      docente.correo,
      docente.estado,
    ]);
    const contenido = [encabezados, ...filas]
      .map((fila) => fila.map(textoCsv).join(';'))
      .join('\r\n');
    const blob = new Blob([`\uFEFF${contenido}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = 'reporte-docentes-por-carrera.csv';
    enlace.click();
    URL.revokeObjectURL(url);
  };

  return <div className="container-fluid py-4 report-print-area report-page">
    <div className="report-page-header mb-4">
      <div className="report-heading-icon"><i className="bi bi-person-lines-fill" /></div>
      <div><span className="report-eyebrow">ANÁLISIS ACADÉMICO</span><h2 className="fw-bold mb-1">Reporte de docentes por carrera</h2><p className="text-muted mb-0">Consulta docentes, asignaturas asignadas y estado según los filtros académicos.</p></div>
    </div>

    <form className="card border-0 shadow-sm mb-4 reporte-docentes-filtros" onSubmit={generarReporte}>
      <div className="card-body row g-3 align-items-end">
        <div className="col-12"><div className="report-filter-heading"><i className="bi bi-sliders2" /><div><h3>Criterios del reporte</h3><p>Selecciona el alcance académico que necesitas consultar.</p></div></div></div>
        <div className="col-12 col-md-6 col-xl-3">
          <label htmlFor="reporte-docentes-facultad" className="form-label">Facultad</label>
          <select id="reporte-docentes-facultad" className="form-select" value={filtros.id_facultad} onChange={(event) => cambiarFiltro('id_facultad', event.target.value)}>
            <option value="">Todas las facultades</option>
            {facultades.map((facultad) => <option key={facultad.id_facultad} value={facultad.id_facultad}>{facultad.nombre}</option>)}
          </select>
        </div>
        <div className="col-12 col-md-6 col-xl-3">
          <label htmlFor="reporte-docentes-carrera" className="form-label">Carrera</label>
          <select id="reporte-docentes-carrera" className="form-select" value={filtros.id_carrera} disabled={!filtros.id_facultad} onChange={(event) => cambiarFiltro('id_carrera', event.target.value)}>
            <option value="">Todas las carreras</option>
            {carreras.map((carrera) => <option key={carrera.id_carrera} value={carrera.id_carrera}>{carrera.nombre}</option>)}
          </select>
        </div>
        <div className="col-12 col-md-6 col-xl-3">
          <label htmlFor="reporte-docentes-asignatura" className="form-label">Asignatura</label>
          <select id="reporte-docentes-asignatura" className="form-select" value={filtros.id_asignatura} disabled={!filtros.id_carrera} onChange={(event) => cambiarFiltro('id_asignatura', event.target.value)}>
            <option value="">Todas las asignaturas</option>
            {asignaturas.map((asignatura) => <option key={asignatura.id_asignatura} value={asignatura.id_asignatura}>{asignatura.codigo} - {asignatura.nombre}</option>)}
          </select>
        </div>
        <div className="col-12 col-md-6 col-xl-3">
          <label htmlFor="reporte-docentes-buscar" className="form-label">Nombre o apellido</label>
          <input id="reporte-docentes-buscar" className="form-control" value={filtros.buscar} onChange={(event) => cambiarFiltro('buscar', event.target.value)} placeholder="Buscar docente" />
        </div>
        <div className="col-12 col-xl-3 ms-xl-auto">
          <button type="submit" className="btn btn-primary w-100" disabled={cargando}>
            {cargando ? 'Generando…' : 'Generar reporte'}
          </button>
        </div>
      </div>
    </form>

    {error && <div className="alert alert-danger report-error" role="alert">{error}</div>}
    {reporte && <section aria-live="polite">
      <div className="report-results-header mb-3">
        <div>
          <span className="report-eyebrow">RESULTADOS</span><h3 className="h5 fw-bold mb-1">Docentes por carrera</h3>
          <span className="report-result-count">{reporte.resumen?.total_registros ?? reporte.data?.length ?? 0} registros</span>
        </div>
        <div className="d-flex gap-2 reporte-docentes-acciones">
          <button type="button" className="btn btn-outline-success" onClick={descargarCsv}>Descargar CSV</button>
          <button type="button" className="btn btn-outline-secondary" onClick={() => window.print()}>Imprimir / PDF</button>
        </div>
      </div>
      <div className="card border-0 shadow-sm">
        <div className="table-responsive report-table-wrapper">
          <table className="table table-hover align-middle mb-0 report-table report-table--docentes">
            <thead className="table-light"><tr>
              <th>Nombre completo</th><th>Carrera</th><th>Asignaturas asignadas</th><th>Correo electrónico</th><th>Estado</th>
            </tr></thead>
            <tbody>
              {(reporte.data || []).map((docente) => <tr key={`${docente.id_usuario}-${docente.carrera}`}>
                <td>{docente.nombre_completo}</td>
                <td>{docente.carrera || 'Sin carrera asignada'}</td>
                <td>{(docente.asignaturas || []).join(', ') || 'Sin materias asignadas'}</td>
                <td>{docente.correo}</td>
                <td><span className={`badge ${docente.estado === 'ACTIVO' ? 'text-bg-success' : 'text-bg-secondary'}`}>{docente.estado}</span></td>
              </tr>)}
              {!reporte.data?.length && <tr><td className="text-center text-muted py-4" colSpan={5}>No hay docentes para los filtros seleccionados.</td></tr>}
            </tbody>
          </table>
        </div>
      </div>
    </section>}
  </div>;
}
