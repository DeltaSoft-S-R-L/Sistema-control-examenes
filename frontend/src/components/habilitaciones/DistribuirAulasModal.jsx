import { useEffect, useState } from 'react';
import api from '../../services/api';

export default function DistribuirAulasModal({ idExamen, onCerrar, onGuardado }) {
  const [propuesta, setPropuesta] = useState(null);
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const ruta = `/examenes/${idExamen}/distribucion-aulas`;

  useEffect(() => {
    const controller = new AbortController();
    api.get(ruta, { signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setPropuesta(data);
      })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err.response?.data?.message || 'No se pudo generar la distribución.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setCargando(false);
      });
    return () => controller.abort();
  }, [ruta]);

  const guardar = async () => {
    setGuardando(true);
    setError('');
    try {
      const { data } = await api.post(ruta, { firma: propuesta.firma });
      onGuardado(data);
    } catch (err) {
      setError(err.response?.data?.message || 'No se pudo guardar la distribución.');
      if (err.response?.status === 409) setPropuesta(null);
    } finally {
      setGuardando(false);
    }
  };

  return (
    <div className="modal d-block" tabIndex={-1} role="dialog" aria-modal="true"
      aria-labelledby="titulo-distribuir-aulas" style={{ backgroundColor: 'rgba(0, 0, 0, 0.5)' }}>
      <div className="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div className="modal-content">
          <div className="modal-header">
            <h2 id="titulo-distribuir-aulas" className="modal-title h5">Distribuir por apellido</h2>
            <button type="button" className="btn-close" aria-label="Cerrar" disabled={guardando} onClick={onCerrar} />
          </div>
          <div className="modal-body">
            {cargando && <p role="status">Generando propuesta…</p>}
            {error && <p className="alert alert-danger" role="alert">{error}</p>}
            {propuesta && (
              <>
                {propuesta.faltantes > 0 && (
                  <p className="alert alert-warning" role="alert">Faltan {propuesta.faltantes} cupos. Agregue un aula antes de guardar.</p>
                )}
                {propuesta.total === 0 && propuesta.faltantes === 0 && (
                  <p>No hay estudiantes habilitados pendientes de aula.</p>
                )}
                {propuesta.aulas.map((aula) => (
                  <section className="mb-3" key={aula.id_asignacion_ambiente}>
                    <h3 className="h6 mb-1">{aula.aula}</h3>
                    <p className="small text-muted mb-1">
                      {aula.asignados + aula.estudiantes.length} de {aula.capacidad} cupos · {aula.estudiantes.length} nuevas asignaciones
                    </p>
                    {aula.estudiantes.length > 0 && (
                      <ul className="mb-0">
                        {aula.estudiantes.map((estudiante) => (
                          <li key={estudiante.id_habilitacion}>{estudiante.nombre}</li>
                        ))}
                      </ul>
                    )}
                  </section>
                ))}
              </>
            )}
          </div>
          <div className="modal-footer">
            <button type="button" className="btn btn-secondary" disabled={guardando} onClick={onCerrar}>Cerrar</button>
            <button type="button" className="btn btn-primary" onClick={guardar}
              disabled={cargando || guardando || !propuesta?.total || propuesta.faltantes > 0}>
              {guardando ? 'Guardando…' : 'Guardar distribución'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
