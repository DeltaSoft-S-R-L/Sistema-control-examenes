import React, { useCallback, useEffect, useMemo, useState } from 'react';
import api from '../../services/api';

export default function ControladoresExamenModal({ isOpen, examen, onClose }) {
  const [asignaciones, setAsignaciones] = useState([]);
  const [candidatos, setCandidatos] = useState([]);
  const [idUsuarioNuevo, setIdUsuarioNuevo] = useState('');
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

  const idsAsignados = useMemo(
    () => new Set(asignaciones.map((item) => Number(item.id_usuario))),
    [asignaciones],
  );
  const disponibles = candidatos.filter((usuario) => !idsAsignados.has(Number(usuario.id_usuario)));

  const agregar = async (event) => {
    event.preventDefault();
    if (!idUsuarioNuevo) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.post(`/examenes/${examen.id_examen}/controladores`, {
        id_usuario: Number(idUsuarioNuevo),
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

  const cambiar = async (asignacion, idUsuario) => {
    if (!idUsuario || Number(idUsuario) === Number(asignacion.id_usuario)) return;
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await api.patch(`/examenes/${examen.id_examen}/controladores/${asignacion.id_controlador_examen}`, {
        id_usuario: Number(idUsuario),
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
              <div className="col-12 col-md-9">
                <label className="form-label fw-semibold" htmlFor="nuevo-controlador">Agregar controlador</label>
                <select
                  id="nuevo-controlador"
                  className="form-select"
                  value={idUsuarioNuevo}
                  onChange={(event) => setIdUsuarioNuevo(event.target.value)}
                  disabled={loading || guardando || disponibles.length === 0}
                >
                  <option value="">{disponibles.length ? 'Seleccione un controlador' : 'No hay controladores disponibles'}</option>
                  {disponibles.map((usuario) => (
                    <option key={usuario.id_usuario} value={usuario.id_usuario}>
                      {usuario.apellido}, {usuario.nombre} · {usuario.correo}
                    </option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-3 d-grid">
                <button type="submit" className="btn btn-primary" disabled={!idUsuarioNuevo || guardando}>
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
                  <thead className="table-light"><tr><th>Controlador</th><th>Correo</th><th className="text-end">Acciones</th></tr></thead>
                  <tbody>
                    {asignaciones.map((asignacion) => {
                      const nombre = [asignacion.usuario?.nombre, asignacion.usuario?.apellido].filter(Boolean).join(' ');
                      const opciones = candidatos.filter((usuario) => (
                        Number(usuario.id_usuario) === Number(asignacion.id_usuario)
                        || !idsAsignados.has(Number(usuario.id_usuario))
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
                              onChange={(event) => cambiar(asignacion, event.target.value)}
                            >
                              {opciones.map((usuario) => (
                                <option key={usuario.id_usuario} value={usuario.id_usuario}>{usuario.apellido}, {usuario.nombre}</option>
                              ))}
                            </select>
                            <small className="text-muted">{nombre}</small>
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
            <div className="small text-muted mt-3">Los cambios afectan únicamente a este examen. El acceso de cada controlador se valida desde el servidor.</div>
          </div>
          <div className="modal-footer">
            <button type="button" className="btn btn-outline-secondary" onClick={onClose}>Cerrar</button>
          </div>
        </div>
      </div>
    </div>
  );
}
