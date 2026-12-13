
import React, { useEffect, useState } from "react";
import api from "../../services/api";

export default function VerMateriasDocenteModal({
  mostrar,
  docente,
  onCerrar,
}) {
  const [materias, setMaterias] = useState([]);
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    if (!mostrar || !docente) return;

    let vigente = true;

    setMaterias([]);
    setError("");
    setCargando(true);

    api
      .get(`/usuarios/${docente.id_usuario}/materias`)
      .then((response) => {
        if (vigente) {
          setMaterias(response.data.materias || []);
        }
      })
      .catch(() => {
        if (vigente) {
          setError("No se pudieron consultar las materias del docente.");
        }
      })
      .finally(() => {
        if (vigente) setCargando(false);
      });

    return () => {
      vigente = false;
    };
  }, [mostrar, docente?.id_usuario]);

  if (!mostrar || !docente) return null;

  return (
    <div
      className="modal d-block"
      tabIndex="-1"
      role="dialog"
      aria-modal="true"
      style={{ backgroundColor: "rgba(0, 0, 0, 0.5)" }}
    >
      <div className="modal-dialog modal-dialog-centered modal-lg">
        <div className="modal-content">
          <div className="modal-header">
            <h5 className="modal-title">
              <i className="bi bi-eye me-2"></i>
              Materias del docente
            </h5>

            <button
              type="button"
              className="btn-close"
              onClick={onCerrar}
              aria-label="Cerrar"
            />
          </div>

          <div className="modal-body">
            <div className="alert alert-light border">
              <div className="text-muted small mb-1">
                DOCENTE
              </div>

              <strong>
                {docente.nombre} {docente.apellido}
              </strong>
            </div>

            {cargando ? (
              <div className="text-center py-4">
                <div
                  className="spinner-border text-primary"
                  role="status"
                >
                  <span className="visually-hidden">
                    Cargando...
                  </span>
                </div>
                <p className="text-muted mt-2">
                  Consultando materias asignadas...
                </p>
              </div>
            ) : error ? (
              <div className="alert alert-danger">
                {error}
              </div>
            ) : materias.length === 0 ? (
              <div className="alert alert-info">
                Este docente todavía no tiene materias asignadas.
              </div>
            ) : (
              <>
                <div className="table-responsive mb-3">
                  <table className="table table-sm align-middle mb-0">
                    <thead>
                      <tr><th scope="col">Código</th><th scope="col">Materia</th><th scope="col">Carrera</th></tr>
                    </thead>
                    <tbody>
                      {materias.map((materia) => (
                        <tr key={`${materia.id_carrera}-${materia.id_asignatura}`}>
                          <td>{materia.codigo}</td>
                          <td>{materia.asignatura}</td>
                          <td>{materia.carrera}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                <div className="d-flex justify-content-between border-top pt-3">
                  <span className="fw-semibold">
                    Total de asignaciones
                  </span>
                  <strong>{materias.length}</strong>
                </div>
              </>
            )}
          </div>

          <div className="modal-footer">
            <button
              type="button"
              className="btn btn-secondary"
              onClick={onCerrar}
            >
              Cerrar
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
