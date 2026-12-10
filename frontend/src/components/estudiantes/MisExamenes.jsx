import React, { useState, useEffect, useRef } from "react";
import api from "../../services/api";

export default function MisExamenes({ habilitarQr = false }) {
  const [examenes, setExamenes] = useState([]);
  const [clasificacion, setClasificacion] = useState({
    activos: [],
    proximos: [],
    anteriores: [],
  });
  const [resumen, setResumen] = useState({
    total: 0,
    activos: 0,
    proximos: 0,
    anteriores: 0,
    con_conflicto: 0,
  });
  const [pestaña, setPestaña] = useState("TODOS");
  const [cargando, setCargando] = useState(true);
  const [actualizando, setActualizando] = useState(false);
  const [error, setError] = useState("");
  const [examenModalQr, setExamenModalQr] = useState(null);
  const [qrSvg, setQrSvg] = useState("");
  const [errorQr, setErrorQr] = useState("");
  const [cargandoQr, setCargandoQr] = useState(false);
  const solicitudQrRef = useRef(0);

  const generarQr = async (examen) => {
    const solicitud = ++solicitudQrRef.current;
    setExamenModalQr(examen);
    setQrSvg("");
    setErrorQr("");
    setCargandoQr(true);

    try {
      const respuesta = await api.get("/estudiante/qr", {
        params: { examen_id: examen.id_examen },
      });
      if (solicitud === solicitudQrRef.current) {
        setQrSvg(respuesta.data?.qr_svg || "");
      }
    } catch (err) {
      if (solicitud === solicitudQrRef.current) {
        setErrorQr(
          err.response?.data?.message ||
            "No se pudo generar el código QR para este examen. Actualiza el estado e inténtalo otra vez.",
        );
      }
    } finally {
      if (solicitud === solicitudQrRef.current) setCargandoQr(false);
    }
  };

  const cerrarQr = () => {
    solicitudQrRef.current += 1;
    setExamenModalQr(null);
    setQrSvg("");
    setErrorQr("");
    setCargandoQr(false);
  };

  const cargarExamenes = async (esRefrescoManual = false) => {
    if (esRefrescoManual) {
      setActualizando(true);
    } else {
      setCargando(true);
    }
    setError("");

    try {
      const res = await api.get("/estudiante/examenes");
      const data = res.data;
      setExamenes(data.examenes || []);
      setClasificacion(
        data.clasificacion || {
          activos: [],
          proximos: [],
          anteriores: [],
        }
      );
      setResumen(
        data.resumen || {
          total: (data.examenes || []).length,
          activos: 0,
          proximos: 0,
          anteriores: 0,
          con_conflicto: 0,
        }
      );
    } catch (err) {
      setError(
        err.response?.data?.message ||
          "No se pudieron cargar tus exámenes asignados."
      );
    } finally {
      setCargando(false);
      setActualizando(false);
    }
  };

  useEffect(() => {
    cargarExamenes();
  }, []);

  const examenesFiltrados = () => {
    switch (pestaña) {
      case "ACTIVOS":
        return clasificacion.activos;
      case "PROXIMOS":
        return clasificacion.proximos;
      case "ANTERIORES":
        return clasificacion.anteriores;
      case "CONFLICTOS":
        return examenes.filter((e) => e.tiene_conflicto);
      case "TODOS":
      default:
        return examenes;
    }
  };

  const listaActual = examenesFiltrados();

  return (
    <section
      data-testid="seccion-mis-examenes"
      style={{
        background: "#ffffff",
        borderRadius: "16px",
        padding: "24px",
        border: "1px solid #e2e8f0",
        boxShadow: "0 4px 14px rgba(15, 23, 42, 0.04)",
        marginTop: "24px",
      }}
    >
      {/* Cabecera */}
      <div
        style={{
          display: "flex",
          justifyContent: "space-between",
          alignItems: "center",
          flexWrap: "wrap",
          gap: "16px",
          marginBottom: "20px",
        }}
      >
        <div>
          <div style={{ display: "flex", alignItems: "center", gap: "10px" }}>
            <h2 style={{ fontSize: "22px", margin: 0, fontWeight: 700 }}>
              Mis exámenes
            </h2>
            <span
              className="badge"
              style={{
                backgroundColor: "#e0e7ff",
                color: "#3730a3",
                fontWeight: 600,
                fontSize: "13px",
              }}
            >
              {resumen.total} en total
            </span>
          </div>
          <p style={{ color: "#64748b", fontSize: "14px", margin: "4px 0 0 0" }}>
            Horarios, ambientes, permisos excepcionales y estado de habilitación.
          </p>
        </div>

        <button
          type="button"
          className="btn btn-outline-primary btn-sm d-flex align-items-center gap-2"
          onClick={() => cargarExamenes(true)}
          disabled={actualizando || cargando}
          data-testid="btn-actualizar-permisos"
        >
          <span
            className={actualizando ? "spinner-border spinner-border-sm" : ""}
            role="status"
            aria-hidden="true"
          />
          {actualizando ? "Actualizando permisos..." : "Actualizar permisos / estado"}
        </button>
      </div>

      {/* Alerta de Conflicto de Horario */}
      {resumen.con_conflicto > 0 && (
        <div
          role="alert"
          data-testid="alerta-conflictos"
          style={{
            backgroundColor: "#fffbeb",
            border: "1px solid #fde68a",
            borderRadius: "12px",
            padding: "16px",
            marginBottom: "20px",
            display: "flex",
            alignItems: "flex-start",
            gap: "12px",
          }}
        >
          <span style={{ fontSize: "20px" }}>⚠️</span>
          <div>
            <h4
              style={{
                fontSize: "15px",
                fontWeight: 700,
                color: "#92400e",
                margin: "0 0 4px 0",
              }}
            >
              Atención: Se detectaron solapamientos de horario
            </h4>
            <p style={{ margin: 0, color: "#b45309", fontSize: "13px" }}>
              Tienes {resumen.con_conflicto} exámenes programados en la misma fecha
              con rangos de tiempo que se cruzan. Revisa las tarjetas señaladas para
              coordinar con tus docentes.
            </p>
          </div>
        </div>
      )}

      {/* Pestañas de Navegación */}
      <div
        className="btn-group mb-4 w-100 flex-wrap"
        role="group"
        aria-label="Pestañas de exámenes"
      >
        <button
          type="button"
          className={`btn ${
            pestaña === "TODOS" ? "btn-primary" : "btn-outline-secondary"
          } btn-sm`}
          onClick={() => setPestaña("TODOS")}
        >
          Todos ({resumen.total})
        </button>
        <button
          type="button"
          className={`btn ${
            pestaña === "ACTIVOS" ? "btn-success" : "btn-outline-secondary"
          } btn-sm`}
          onClick={() => setPestaña("ACTIVOS")}
        >
          Activos ({resumen.activos})
        </button>
        <button
          type="button"
          className={`btn ${
            pestaña === "PROXIMOS" ? "btn-primary" : "btn-outline-secondary"
          } btn-sm`}
          onClick={() => setPestaña("PROXIMOS")}
        >
          Próximos ({resumen.proximos})
        </button>
        <button
          type="button"
          className={`btn ${
            pestaña === "ANTERIORES" ? "btn-secondary" : "btn-outline-secondary"
          } btn-sm`}
          onClick={() => setPestaña("ANTERIORES")}
        >
          Anteriores ({resumen.anteriores})
        </button>
        {resumen.con_conflicto > 0 && (
          <button
            type="button"
            className={`btn ${
              pestaña === "CONFLICTOS" ? "btn-warning" : "btn-outline-warning"
            } btn-sm`}
            onClick={() => setPestaña("CONFLICTOS")}
          >
            Con Conflicto ({resumen.con_conflicto})
          </button>
        )}
      </div>

      {/* Mensajes de error o carga */}
      {cargando ? (
        <p className="text-muted text-center py-4">Cargando tus exámenes...</p>
      ) : error ? (
        <div className="alert alert-danger" role="alert">
          {error}
        </div>
      ) : listaActual.length === 0 ? (
        <div
          style={{
            textAlign: "center",
            padding: "36px 16px",
            border: "1px dashed #cbd5e1",
            borderRadius: "12px",
            color: "#64748b",
          }}
        >
          <p style={{ margin: 0, fontSize: "15px" }}>
            No hay exámenes en esta categoría ({pestaña.toLowerCase()}).
          </p>
        </div>
      ) : (
        /* Cuadrícula de tarjetas de examen */
        <div style={{ display: "grid", gap: "16px" }}>
          {listaActual.map((ex) => {
            const esActivo = ex.categoria === "ACTIVO";
            const esInhabilitado =
              ex.estado_habilitacion === "INHABILITADO" ||
              ex.estado_habilitacion === "EXPULSADO";

            return (
              <div
                key={ex.id_examen}
                data-testid={`examen-card-${ex.id_examen}`}
                style={{
                  border: ex.tiene_conflicto
                    ? "2px solid #f59e0b"
                    : esActivo
                    ? "2px solid #10b981"
                    : "1px solid #e2e8f0",
                  borderRadius: "12px",
                  padding: "18px 20px",
                  backgroundColor: esActivo ? "#f0fdf4" : "#ffffff",
                  transition: "all 0.2s ease",
                }}
              >
                {/* Cabecera de la tarjeta */}
                <div
                  style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "flex-start",
                    flexWrap: "wrap",
                    gap: "12px",
                    marginBottom: "12px",
                  }}
                >
                  <div>
                    <span
                      style={{
                        fontSize: "12px",
                        color: "#64748b",
                        fontWeight: 600,
                        textTransform: "uppercase",
                      }}
                    >
                      {ex.codigo_asignatura
                        ? `${ex.codigo_asignatura} · `
                        : ""}
                      {ex.asignatura || "Materia no especificada"}
                    </span>
                    <h3
                      style={{
                        fontSize: "18px",
                        fontWeight: 700,
                        margin: "2px 0 0 0",
                        color: "#1e293b",
                      }}
                    >
                      {ex.nombre}
                    </h3>
                  </div>

                  <div style={{ display: "flex", gap: "6px", flexWrap: "wrap" }}>
                    {/* Badge de categoría temporal */}
                    <span
                      className={`badge ${
                        ex.categoria === "ACTIVO"
                          ? "bg-success"
                          : ex.categoria === "PROXIMO"
                          ? "bg-primary"
                          : "bg-secondary"
                      }`}
                    >
                      {ex.categoria}
                    </span>

                    {/* Badge de estado de habilitación */}
                    <span
                      className={`badge ${
                        ex.estado_habilitacion === "HABILITADO"
                          ? "bg-success-subtle text-success-emphasis border border-success-subtle"
                          : ex.estado_habilitacion === "INHABILITADO" ||
                            ex.estado_habilitacion === "EXPULSADO"
                          ? "bg-danger text-white"
                          : "bg-warning-subtle text-warning-emphasis"
                      }`}
                    >
                      {ex.estado_habilitacion || "PENDIENTE"}
                    </span>

                    {ex.tiene_conflicto && (
                      <span className="badge bg-warning text-dark">
                        ⚠️ Conflicto
                      </span>
                    )}
                  </div>
                </div>

                {/* Conflictos de horario si los hay */}
                {ex.tiene_conflicto && ex.conflictos?.length > 0 && (
                  <div
                    style={{
                      background: "#fef3c7",
                      border: "1px solid #fcd34d",
                      borderRadius: "8px",
                      padding: "10px 14px",
                      marginBottom: "12px",
                      fontSize: "13px",
                      color: "#92400e",
                    }}
                  >
                    <strong>Traslape detectado con:</strong>
                    <ul style={{ margin: "4px 0 0 0", paddingLeft: "18px" }}>
                      {ex.conflictos.map((c, idx) => (
                        <li key={idx}>
                          {c.mensaje} ({c.horario})
                        </li>
                      ))}
                    </ul>
                  </div>
                )}

                {/* Motivo de inhabilitación o expulsión */}
                {esInhabilitado && ex.motivo_inhabilitacion && (
                  <div
                    style={{
                      background: "#fef2f2",
                      border: "1px solid #fecaca",
                      borderRadius: "8px",
                      padding: "10px 14px",
                      marginBottom: "12px",
                      fontSize: "13px",
                      color: "#991b1b",
                    }}
                  >
                    <strong>Motivo de inhabilitación:</strong>{" "}
                    {ex.motivo_inhabilitacion}
                    {ex.motivo_tipo && (
                      <span style={{ opacity: 0.85 }}> ({ex.motivo_tipo})</span>
                    )}
                  </div>
                )}

                {/* Detalles de Horario y Ambiente */}
                <div
                  style={{
                    display: "grid",
                    gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))",
                    gap: "12px",
                    background: "#f8fafc",
                    padding: "12px 14px",
                    borderRadius: "8px",
                    fontSize: "13px",
                    marginBottom: "12px",
                  }}
                >
                  <div>
                    <span style={{ color: "#64748b" }}>Fecha:</span>{" "}
                    <strong>{ex.fecha || "Por confirmar"}</strong>
                  </div>
                  <div>
                    <span style={{ color: "#64748b" }}>Horario:</span>{" "}
                    <strong>
                      {ex.hora_inicio || "--:--"} -{" "}
                      {ex.hora_fin_estimada || "--:--"}
                    </strong>{" "}
                    ({ex.duracion_minutos} min)
                  </div>
                  <div>
                    <span style={{ color: "#64748b" }}>Ambiente:</span>{" "}
                    <strong>
                      {ex.ambiente?.nombre ||
                        (ex.ambientes?.length
                          ? ex.ambientes.map((a) => a.nombre).join(", ")
                          : "Por asignar")}
                    </strong>
                    {ex.ambiente?.codigo && (
                      <span style={{ color: "#64748b" }}>
                        {" "}
                        [{ex.ambiente.codigo}]
                      </span>
                    )}
                  </div>
                </div>

                {/* Permisos excepcionales y normas particulares */}
                {ex.permisos_excepcionales?.length > 0 && (
                  <div style={{ marginBottom: "12px" }}>
                    <span
                      style={{
                        fontSize: "12px",
                        fontWeight: 700,
                        color: "#0f766e",
                        display: "block",
                        marginBottom: "4px",
                      }}
                    >
                      🛡️ Permisos excepcionales autorizados:
                    </span>
                    <div style={{ display: "flex", flexWrap: "wrap", gap: "6px" }}>
                      {ex.permisos_excepcionales.map((p, idx) => (
                        <span
                          key={p.id || idx}
                          className="badge"
                          style={{
                            backgroundColor: "#ccfbf1",
                            color: "#115e59",
                            fontSize: "12px",
                            padding: "6px 10px",
                          }}
                        >
                          {p.descripcion}
                        </span>
                      ))}
                    </div>
                  </div>
                )}

                {/* Incidencias del estudiante */}
                {ex.incidencias?.length > 0 && (
                  <div style={{ marginBottom: "12px" }}>
                    <span
                      style={{
                        fontSize: "12px",
                        fontWeight: 700,
                        color: "#b91c1c",
                        display: "block",
                        marginBottom: "4px",
                      }}
                    >
                      📋 Incidencias registradas:
                    </span>
                    <div style={{ display: "flex", flexWrap: "wrap", gap: "6px" }}>
                      {ex.incidencias.map((inc) => (
                        <span
                          key={inc.id_incidencia}
                          className="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"
                          style={{ fontSize: "12px", padding: "6px 10px" }}
                        >
                          {inc.tipo}: {inc.descripcion}
                        </span>
                      ))}
                    </div>
                  </div>
                )}

                {/* Pie de la tarjeta con acción de QR */}
                {habilitarQr && ex.estado_habilitacion === "HABILITADO" && <div
                  style={{
                    display: "flex",
                    justifyContent: "flex-end",
                    gap: "10px",
                    marginTop: "8px",
                  }}
                >
                  <button
                    type="button"
                    className="btn btn-outline-dark btn-sm d-flex align-items-center gap-1"
                    onClick={() => generarQr(ex)}
                    data-testid={`btn-ver-qr-${ex.id_examen}`}
                  >
                    <span>📱</span> Presentar QR para este examen
                  </button>
                </div>}
              </div>
            );
          })}
        </div>
      )}

      {/* Modal / Diálogo de QR para el examen si no se delegó al padre */}
      {examenModalQr && (
        <div
          className="modal show d-block"
          tabIndex="-1"
          style={{ backgroundColor: "rgba(0,0,0,0.5)" }}
          role="dialog"
          aria-modal="true"
        >
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content">
              <div className="modal-header">
                <h5 className="modal-title font-bold">
                  QR de Acceso - {examenModalQr.nombre}
                </h5>
                <button
                  type="button"
                  className="btn-close"
                  onClick={cerrarQr}
                  aria-label="Cerrar"
                />
              </div>
              <div className="modal-body text-center">
                <p className="text-muted small mb-2">
                  Materia: {examenModalQr.asignatura} | Ambiente:{" "}
                  {examenModalQr.ambiente?.nombre || "General"}
                </p>
                {cargandoQr && <p role="status">Generando código QR...</p>}
                {errorQr && <p role="alert" className="text-danger">{errorQr}</p>}
                {qrSvg && <div
                  className="qr-svg-contenedor d-inline-block p-3 border rounded bg-white my-2"
                  dangerouslySetInnerHTML={{ __html: qrSvg }}
                />}
                <p className="text-muted small mt-2">
                  Presenta este código en la puerta del aula para registrar tu
                  ingreso.
                </p>
              </div>
              <div className="modal-footer">
                <button
                  type="button"
                  className="btn btn-secondary"
                  onClick={cerrarQr}
                >
                  Cerrar
                </button>
                {errorQr && (
                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => generarQr(examenModalQr)}
                  >
                    Intentar de nuevo
                  </button>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}
