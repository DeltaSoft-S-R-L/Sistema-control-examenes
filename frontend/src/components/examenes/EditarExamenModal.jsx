import React, { useState, useEffect } from 'react';
import api from '../../services/api';

export default function EditarExamenModal({ isOpen, examen, onClose, onSuccess }) {
  const [formData, setFormData] = useState({
    id_asignatura: '',
    nombre: '',
    fecha: '',
    hora_inicio: '',
    duracion_minutos: 90,
    id_ambiente: '',
    descripcion: '',
    estado: 'PROGRAMADO',
    requiere_foto: false,
  });

  const [asignaturas, setAsignaturas] = useState([]);
  const [ambientes, setAmbientes] = useState([]);
  const [errorAmbientes, setErrorAmbientes] = useState(null);
  const [cargandoAmbientes, setCargandoAmbientes] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    if (isOpen && examen) {
      setError(null);
      cargarCatalogos();

      // Formatear fecha a YYYY-MM-DD
      const fechaFormateada = examen.fecha
        ? String(examen.fecha).substring(0, 10)
        : '';

      // Formatear hora a HH:mm
      const horaFormateada = examen.hora_inicio
        ? String(examen.hora_inicio).substring(0, 5)
        : '';

      // Extraer IDs de ambientes asignados si existen
      const ambientesAsignados =
        examen.asignaciones_ambiente && examen.asignaciones_ambiente.length > 0
          ? examen.asignaciones_ambiente.map((a) => Number(a.id_ambiente)).filter(Boolean)
          : [];

      setFormData({
        id_asignatura: examen.id_asignatura ? String(examen.id_asignatura) : '',
        nombre: examen.nombre || '',
        fecha: fechaFormateada,
        hora_inicio: horaFormateada,
        duracion_minutos: examen.duracion_minutos || 90,
        id_ambiente: ambientesAsignados.length > 0 ? String(ambientesAsignados[0]) : '',
        id_ambientes: ambientesAsignados,
        descripcion: examen.descripcion || '',
        estado: (examen.estado || 'PROGRAMADO').toUpperCase(),
        requiere_foto: Boolean(examen.requiere_foto),
      });
    }
  }, [isOpen, examen]);

  const cargarCatalogos = async () => {
    setCargandoAmbientes(true);
    setErrorAmbientes(null);
    const [resAsig, resAmb] = await Promise.allSettled([
      api.get('/asignaturas'),
      api.get('/ambientes'),
    ]);

    if (resAsig.status === 'fulfilled') {
      setAsignaturas(resAsig.value.data.data || resAsig.value.data || []);
    } else {
      setAsignaturas([]);
      console.error('Error al cargar asignaturas:', resAsig.reason);
      setError('No se pudieron cargar las asignaturas. Cierre y vuelva a abrir el formulario.');
    }

    if (resAmb.status === 'fulfilled') {
      setAmbientes(resAmb.value.data.data || resAmb.value.data || []);
    } else {
      setAmbientes([]);
      console.error('Error al cargar ambientes:', resAmb.reason);
      setErrorAmbientes('No se pudieron cargar los ambientes. Recargue la página e inténtelo de nuevo.');
    }
    setCargandoAmbientes(false);
  };

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    setFormData((prev) => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!examen) return;

    setError(null);
    setLoading(true);

    try {
      const selectedAmbientes = (formData.id_ambientes && formData.id_ambientes.length > 0)
        ? formData.id_ambientes.map(Number)
        : (formData.id_ambiente ? [Number(formData.id_ambiente)] : []);

      const payload = {
        ...formData,
        id_asignatura: Number(formData.id_asignatura),
        duracion_minutos: Number(formData.duracion_minutos),
        id_ambiente: selectedAmbientes.length > 0 ? selectedAmbientes[0] : null,
        id_ambientes: selectedAmbientes,
      };

      await api.put(`/examenes/${examen.id_examen}`, payload);

      if (onSuccess) onSuccess('Examen actualizado correctamente.');
      if (onClose) onClose();
    } catch (err) {
      setError(
        err.response?.data?.message ||
          (err.response?.data?.errors
            ? Object.values(err.response.data.errors).flat().join(', ')
            : 'Error al actualizar el examen. Verifique los datos.')
      );
    } finally {
      setLoading(false);
    }
  };

  if (!isOpen || !examen) return null;

  return (
    <div
      className="modal fade show d-block"
      tabIndex="-1"
      style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}
    >
      <div className="modal-dialog modal-lg modal-dialog-centered">
        <div className="modal-content border-0 rounded-4 shadow-lg">
          <div className="modal-header bg-warning-subtle text-dark border-bottom rounded-top-4">
            <h5 className="modal-title fw-bold">
              <i className="bi bi-pencil-square me-2 text-warning"></i>Modificar Sesión de Examen
            </h5>
            <button
              type="button"
              className="btn-close"
              onClick={onClose}
              disabled={loading}
              aria-label="Cerrar"
            ></button>
          </div>

          <form onSubmit={handleSubmit}>
            <div className="modal-body p-4">
              {error && (
                <div className="alert alert-danger py-2 d-flex align-items-center" role="alert">
                  <i className="bi bi-exclamation-triangle-fill me-2"></i>
                  <div>{error}</div>
                </div>
              )}

              <div className="row g-3">
                <div className="col-12 col-md-8">
                  <label className="form-label fw-semibold">Nombre del Examen *</label>
                  <input
                    type="text"
                    name="nombre"
                    className="form-control"
                    placeholder="Ej. Primer Parcial - Ingeniería de Software"
                    value={formData.nombre}
                    onChange={handleChange}
                    required
                  />
                </div>

                <div className="col-12 col-md-4">
                  <label className="form-label fw-semibold">Asignatura *</label>
                  <select
                    name="id_asignatura"
                    className="form-select"
                    value={formData.id_asignatura}
                    onChange={handleChange}
                    required
                  >
                    <option value="">Seleccione...</option>
                    {asignaturas.map((asig) => (
                      <option key={asig.id_asignatura} value={asig.id_asignatura}>
                        {asig.codigo} - {asig.nombre}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="col-12 col-md-4">
                  <label className="form-label fw-semibold">Fecha *</label>
                  <input
                    type="date"
                    name="fecha"
                    className="form-control"
                    value={formData.fecha}
                    onChange={handleChange}
                    required
                  />
                </div>

                <div className="col-12 col-md-4">
                  <label className="form-label fw-semibold">Hora de Inicio *</label>
                  <input
                    type="time"
                    name="hora_inicio"
                    className="form-control"
                    value={formData.hora_inicio}
                    onChange={handleChange}
                    required
                  />
                </div>

                <div className="col-12 col-md-4">
                  <label className="form-label fw-semibold">Duración (minutos) *</label>
                  <input
                    type="number"
                    name="duracion_minutos"
                    className="form-control"
                    min="15"
                    max="300"
                    placeholder="90"
                    value={formData.duracion_minutos}
                    onChange={handleChange}
                    required
                  />
                </div>

                <div className="col-12 col-md-6">
                  <label className="form-label fw-semibold">
                    Ambientes / Aulas Asignadas (Opcional - Puede seleccionar varios)
                  </label>
                  <div
                    className="border rounded p-2 bg-white"
                    style={{ maxHeight: '140px', overflowY: 'auto' }}
                  >
                    {cargandoAmbientes ? (
                      <span className="text-muted small">Cargando ambientes...</span>
                    ) : errorAmbientes ? (
                      <span className="text-danger small">{errorAmbientes}</span>
                    ) : ambientes.length === 0 ? (
                      <span className="text-muted small">No hay ambientes registrados.</span>
                    ) : (
                      ambientes.map((amb) => {
                        const checked = (formData.id_ambientes || []).includes(Number(amb.id_ambiente));
                        const mantenimiento = amb.estado_administrativo === 'NO_DISPONIBLE';
                        return (
                          <div key={amb.id_ambiente} className="form-check mb-1">
                            <input
                              className="form-check-input"
                              type="checkbox"
                              id={`ambiente-edit-${amb.id_ambiente}`}
                              disabled={mantenimiento && !checked}
                              checked={checked}
                              onChange={(e) => {
                                const id = Number(amb.id_ambiente);
                                setFormData((prev) => {
                                  const actuales = prev.id_ambientes || [];
                                  const nuevos = e.target.checked
                                    ? [...actuales, id]
                                    : actuales.filter((x) => x !== id);
                                  return {
                                    ...prev,
                                    id_ambientes: nuevos,
                                    id_ambiente: nuevos.length > 0 ? String(nuevos[0]) : '',
                                  };
                                });
                              }}
                            />
                            <label
                              className="form-check-label small"
                              htmlFor={`ambiente-edit-${amb.id_ambiente}`}
                            >
                              <strong>{amb.codigo ? `${amb.codigo} - ${amb.nombre}` : amb.nombre}</strong>{' '}
                              <span className="text-muted">
                                ({amb.capacidad} asientos · {mantenimiento
                                  ? 'NO DISPONIBLE por mantenimiento'
                                  : amb.estado === 'OCUPADO'
                                    ? 'OCUPADO ahora; se validará el horario'
                                    : 'DISPONIBLE'})
                              </span>
                            </label>
                          </div>
                        );
                      })
                    )}
                  </div>
                  <small className="text-muted d-block mt-1">
                    {(formData.id_ambientes || []).length} ambiente(s) seleccionado(s)
                  </small>
                </div>

                <div className="col-12 col-md-6">
                  <label className="form-label fw-semibold">Estado del Examen *</label>
                  <select
                    name="estado"
                    className="form-select"
                    value={formData.estado}
                    onChange={handleChange}
                    required
                  >
                    <option value="PROGRAMADO">PROGRAMADO</option>
                    <option value="EN_CURSO">EN CURSO</option>
                    <option value="FINALIZADO">FINALIZADO</option>
                    <option value="CANCELADO">CANCELADO</option>
                  </select>
                </div>

                <div className="col-12">
                  <div className="form-check form-switch">
                    <input
                      className="form-check-input"
                      type="checkbox"
                      role="switch"
                      id="examen-editar-requiere-foto"
                      name="requiere_foto"
                      checked={formData.requiere_foto}
                      onChange={handleChange}
                    />
                    <label className="form-check-label fw-semibold" htmlFor="examen-editar-requiere-foto">
                      Exigir fotografía válida para este examen
                    </label>
                  </div>
                  <small className="form-text text-muted">Solo cumple el requisito una fotografía registrada y aprobada.</small>
                </div>

                <div className="col-12">
                  <label className="form-label fw-semibold">Descripción o Instrucciones</label>
                  <textarea
                    name="descripcion"
                    rows="3"
                    className="form-control"
                    placeholder="Detalles sobre el examen..."
                    value={formData.descripcion}
                    onChange={handleChange}
                  ></textarea>
                </div>
              </div>
            </div>

            <div className="modal-footer bg-light rounded-bottom-4">
              <button
                type="button"
                className="btn btn-outline-secondary"
                onClick={onClose}
                disabled={loading}
              >
                Cancelar
              </button>
              <button type="submit" className="btn btn-warning fw-semibold text-dark" disabled={loading}>
                {loading ? (
                  <>
                    <span className="spinner-border spinner-border-sm me-2" role="status"></span>
                    Guardando cambios...
                  </>
                ) : (
                  <>
                    <i className="bi bi-check2-circle me-1"></i>Guardar Cambios
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  );
}
