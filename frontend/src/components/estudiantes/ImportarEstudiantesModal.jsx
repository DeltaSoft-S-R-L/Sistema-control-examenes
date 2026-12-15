import React, { useEffect, useState } from "react";
import api from "../../services/api";

export default function ImportarEstudiantesModal({
  mostrar,
  onCerrar,
  onImportado,
  esDocente = false,
  materias = [],
  cargandoMaterias = false,
}) {
  const [archivo, setArchivo] = useState(null);
  const [idAsignatura, setIdAsignatura] = useState("");
  const [idCarrera, setIdCarrera] = useState("");
  const carrerasDestino = materias.find((materia) => String(materia.id_asignatura) === idAsignatura)?.carreras ?? [];
  const [error, setError] = useState("");
  const [verificando, setVerificando] = useState(false);
  const [previsualizacion, setPrevisualizacion] = useState(null);
  const [importando, setImportando] = useState(false);
  const [resultado, setResultado] = useState(null);

  useEffect(() => {
    if (mostrar) {
      setArchivo(null);
      setIdAsignatura("");
      setIdCarrera("");
      setError("");
      setPrevisualizacion(null);
      setResultado(null);
      setVerificando(false);
      setImportando(false);
    }
  }, [mostrar]);

  if (!mostrar) {
    return null;
  }

  const handleArchivo = (e) => {
    const seleccionado = e.target.files?.[0] || null;

    setError("");
    setPrevisualizacion(null);
    setResultado(null);

    if (!seleccionado) {
      setArchivo(null);
      return;
    }

    const extension = seleccionado.name.split(".").pop()?.toLowerCase();

    if (extension !== "csv") {
      setArchivo(null);
      setError("Seleccione un archivo en formato CSV.");
      e.target.value = "";
      return;
    }

    setArchivo(seleccionado);
  };

  const crearDatosFormulario = () => {
    const formData = new FormData();
    formData.append("archivo", archivo);
    if (esDocente && idAsignatura) {
      formData.append("id_asignatura", idAsignatura);
    }
    if (esDocente && idCarrera) formData.append("id_carrera", idCarrera);
    return formData;
  };

  const handleVerificar = async () => {
    if (!archivo) {
      setError("Seleccione un archivo CSV para continuar.");
      return;
    }

    if (esDocente && !idAsignatura) {
      setError("Seleccione la materia de destino antes de verificar.");
      return;
    }

    setVerificando(true);
    setError("");
    setPrevisualizacion(null);
    setResultado(null);

    try {
      const response = await api.post("/estudiantes/importar/verificar", crearDatosFormulario(), {
        headers: {
          "Content-Type": "multipart/form-data",
        },
      });

      setPrevisualizacion(response.data);
    } catch (err) {
      const mensaje =
        err.response?.data?.message ||
        "No se pudo verificar el archivo de estudiantes.";

      setError(mensaje);
    } finally {
      setVerificando(false);
    }
  };

  const handleSubmit = async (e) => {
    e.preventDefault();

    if (!previsualizacion) {
      setError("Verifique el archivo antes de confirmar la importación.");
      return;
    }

    if (previsualizacion.resumen?.importables < 1) {
      setError("No hay filas válidas para importar.");
      return;
    }

    setImportando(true);
    setError("");
    setResultado(null);

    try {
      const response = await api.post("/estudiantes/importar", crearDatosFormulario(), {
        headers: {
          "Content-Type": "multipart/form-data",
        },
      });

      setResultado(response.data);

      if (response.data.importados > 0) {
        onImportado(response.data);
      }
    } catch (err) {
      const mensaje =
        err.response?.data?.message ||
        "No se pudo importar el archivo de estudiantes.";

      setError(mensaje);
    } finally {
      setImportando(false);
    }
  };

  const cerrarModal = () => {
    if (!importando && !verificando) {
      onCerrar();
    }
  };

  return (
    <>
      <div
        className="modal fade show d-block"
        tabIndex="-1"
        role="dialog"
        aria-modal="true"
      >
        <div className="modal-dialog modal-lg modal-dialog-centered mx-auto">
          <div className="modal-content border-0 shadow">
            <div className="modal-header px-3 px-md-4 py-3 bg-primary text-white">
              <div className="pe-3">
                <h5 className="modal-title fw-bold">Importar estudiantes</h5>

                <p className="small mb-0 mt-1 text-white-50">
                  Cargue una lista de estudiantes mediante un archivo CSV.
                </p>
              </div>

              <button
                type="button"
                className="btn-close btn-close-white"
                onClick={cerrarModal}
                disabled={importando || verificando}
                aria-label="Cerrar"
              ></button>
            </div>

            <form onSubmit={handleSubmit} noValidate>
              <div className="modal-body px-3 px-md-4 py-4">
                {error && (
                  <div
                    className="alert alert-danger d-flex align-items-center"
                    role="alert"
                  >
                    <i className="bi bi-exclamation-triangle-fill me-2"></i>
                    {error}
                  </div>
                )}

                {resultado && (
                  <div
                    className={`alert ${
                      resultado.errores?.length
                        ? "alert-warning"
                        : "alert-success"
                    }`}
                    role="alert"
                  >
                    <div className="fw-semibold mb-1">
                      Proceso de importación finalizado
                    </div>

                    <div>Estudiantes importados: {resultado.importados}</div>
                    <div>Ya asociados a la materia: {resultado.ya_asociados || 0}</div>

                    {resultado.errores?.length > 0 && (
                      <div className="mt-3">
                        <div className="fw-semibold mb-2">
                          Filas con errores:
                        </div>

                        <ul className="mb-0">
                          {resultado.errores.map((item, index) => (
                            <li key={`${item.fila}-${index}`}>
                              Fila {item.fila}: {item.mensaje}
                            </li>
                          ))}
                        </ul>
                      </div>
                    )}
                  </div>
                )}

                <div className="mb-4">
                  <h6 className="fw-bold mb-1">Archivo de estudiantes</h6>

                  <p className="text-muted small mb-3">
                    Seleccione el archivo CSV que contiene la lista de
                    estudiantes que desea registrar.
                  </p>

                  <label
                    htmlFor="archivo-estudiantes"
                    className="form-label fw-semibold"
                  >
                    Archivo CSV
                    <span className="text-danger ms-1">*</span>
                  </label>

                  <input
                    id="archivo-estudiantes"
                    type="file"
                    className="form-control"
                    accept=".csv,text/csv"
                    onChange={handleArchivo}
                    disabled={importando || verificando}
                  />

                  <div className="form-text">
                    Tamaño máximo permitido: 2 MB.
                  </div>
                </div>

                {esDocente && (
                  <div className="mb-4">
                    <label htmlFor="materia-destino-importacion" className="form-label fw-semibold">
                      Materia de destino <span className="text-danger">*</span>
                    </label>
                    <select
                      id="materia-destino-importacion"
                      className="form-select"
                      required
                      value={idAsignatura}
                      onChange={(e) => {
                        setIdAsignatura(e.target.value);
                        setIdCarrera("");
                        setPrevisualizacion(null);
                        setResultado(null);
                        setError("");
                      }}
                      disabled={verificando || importando}
                    >
                      <option value="">Seleccione una materia autorizada</option>
                      {materias.map((materia) => (
                        <option key={materia.id_asignatura} value={materia.id_asignatura}>
                          {materia.codigo} · {materia.asignatura}
                        </option>
                      ))}
                    </select>
                    {carrerasDestino.length > 1 && (
                      <div className="mt-3">
                        <label htmlFor="carrera-destino-importacion" className="form-label fw-semibold">
                          Carrera de destino
                        </label>
                        <select
                          id="carrera-destino-importacion"
                          className="form-select"
                          value={idCarrera}
                          disabled={verificando || importando}
                          onChange={(e) => {
                            setIdCarrera(e.target.value);
                            setPrevisualizacion(null);
                            setResultado(null);
                            setError("");
                          }}
                        >
                          <option value="">Usar la carrera indicada en el CSV</option>
                          {carrerasDestino.map((carrera) => (
                            <option key={carrera.id_carrera} value={carrera.id_carrera}>
                              {carrera.codigo} · {carrera.nombre}
                            </option>
                          ))}
                        </select>
                        <div className="form-text">Selecciona una carrera si tu CSV no incluye esa columna.</div>
                      </div>
                    )}
                    {materias.length === 0 && !cargandoMaterias && (
                      <div className="form-text text-danger">
                        No tiene materias asignadas para importar estudiantes.
                      </div>
                    )}
                  </div>
                )}

                {previsualizacion && (
                  <div className="mb-4" role="status">
                    <div className="alert alert-info">
                      <div className="fw-semibold">{previsualizacion.message}</div>
                      {previsualizacion.materia_destino && (
                        <div>
                          Materia de destino: {previsualizacion.materia_destino.codigo} · {previsualizacion.materia_destino.nombre}
                        </div>
                      )}
                      <div className="mt-2">
                        Total: {previsualizacion.resumen?.total_registros ?? previsualizacion.resumen?.filas ?? 0} ·
                        Nuevos: {previsualizacion.resumen?.nuevos || 0} · Existentes en el sistema: {previsualizacion.resumen?.existentes || 0} ·
                        Ya asociadas a la materia: {previsualizacion.resumen?.previamente_asociados || 0} ·
                        Duplicados: {previsualizacion.resumen?.duplicados || 0} · Incorrectos: {previsualizacion.resumen?.incorrectos ?? previsualizacion.resumen?.con_errores ?? 0} ·
                        Válidos para importar: {previsualizacion.resumen?.validos_para_importar ?? previsualizacion.resumen?.importables ?? 0}
                      </div>
                    </div>
                    {previsualizacion.resumen?.importables < 1 && (
                      <div className="alert alert-warning" role="alert">
                        No hay filas válidas para confirmar. Corrija el CSV y vuelva a verificarlo.
                      </div>
                    )}

                    <div className="table-responsive border rounded">
                      <table className="table table-sm table-striped align-middle mb-0">
                        <thead>
                          <tr>
                            <th>Fila</th>
                            <th>Estudiante</th>
                            <th>CI / SIS</th>
                            <th>Asignatura(s)</th>
                            <th>Resultado</th>
                          </tr>
                        </thead>
                        <tbody>
                          {(previsualizacion.data || []).map((fila) => (
                            <tr key={fila.fila}>
                              <td>{fila.fila}</td>
                              <td>{[fila.apellido, fila.nombre].filter(Boolean).join(" ") || "—"}</td>
                              <td>{[fila.ci, fila.codigo_universitario].filter(Boolean).join(" / ") || "—"}</td>
                              <td>{fila.asignaturas || "—"}</td>
                              <td>
                                <span className={`badge ${fila.estado === "NUEVO" ? "text-bg-success" : fila.estado === "EXISTENTE" ? "text-bg-primary" : fila.estado === "YA_ASOCIADO" ? "text-bg-secondary" : fila.estado === "DUPLICADO" ? "text-bg-warning" : "text-bg-danger"}`}>
                                  {fila.estado}
                                </span>
                                {fila.errores?.length > 0 && (
                                  <ul className="small text-danger mb-0 mt-1 ps-3">
                                    {fila.errores.map((detalle, index) => <li key={index}>{detalle}</li>)}
                                  </ul>
                                )}
                              </td>
                            </tr>
                          ))}
                          {previsualizacion.data?.length === 0 && (
                            <tr><td colSpan="5" className="text-center text-muted py-3">El CSV no contiene filas de estudiantes.</td></tr>
                          )}
                        </tbody>
                      </table>
                    </div>
                  </div>
                )}

                {archivo && (
                  <div className="border rounded-3 p-3 mb-4 bg-light">
                    <div className="d-flex align-items-center gap-3">
                      <i className="bi bi-file-earmark-spreadsheet fs-3 text-success"></i>

                      <div className="overflow-hidden">
                        <div className="fw-semibold text-truncate">
                          {archivo.name}
                        </div>

                        <div className="text-muted small">
                          {(archivo.size / 1024).toFixed(1)} KB
                        </div>
                      </div>
                    </div>
                  </div>
                )}

                <div className="border rounded-3 p-3">
                  <div className="d-flex gap-2">
                    <i className="bi bi-info-circle text-primary"></i>

                    <div>
                      <div className="fw-semibold mb-2">Formato requerido</div>

                      <p className="text-muted small mb-2">
                        La primera fila del archivo debe contener estas columnas
                        en el siguiente orden:
                      </p>

                      <code className="small">
                        ci,codigo_universitario,nombre,apellido,correo,estado,carrera
                      </code>

                      <p className="text-muted small mt-3 mb-2">
                        El estado debe ser ACTIVO o INACTIVO. El correo
                        electrónico es obligatorio para todos los estudiantes y
                        debe tener un formato válido, por ejemplo:
                        estudiante@universidad.edu.
                      </p>

                      {esDocente && (
                        <>
                          <p className="text-muted small mb-2">
                            Usa este encabezado corto si seleccionas la carrera de destino
                            o si la materia tiene una sola carrera asignada a tu cuenta.
                          </p>
                          <code className="small">ci,codigo_universitario,nombre,apellido,correo,estado</code>
                        </>
                      )}

                      <p className="text-muted small mt-2 mb-0">
                        En carrera ingrese el código de la carrera, por ejemplo
                        SIS. El sistema usa la materia de destino seleccionada.
                        Si tu archivo incluye la columna opcional asignaturas,
                        puedes indicar códigos autorizados separados por |.
                      </p>
                    </div>
                  </div>
                </div>
              </div>

              <div className="modal-footer px-3 px-md-4 py-3 bg-white">
                <div className="d-flex flex-column flex-sm-row justify-content-end gap-2 w-100">
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={cerrarModal}
                    disabled={importando || verificando}
                  >
                    Cerrar
                  </button>

                  <button
                    type="button"
                    className="btn btn-outline-primary"
                    onClick={handleVerificar}
                    disabled={!archivo || (esDocente && !idAsignatura) || verificando || importando}
                  >
                    {verificando ? (
                      <><span className="spinner-border spinner-border-sm me-2"></span>Verificando...</>
                    ) : (
                      <><i className="bi bi-search me-2"></i>Verificar información</>
                    )}
                  </button>

                  <button
                    type="submit"
                    className="btn btn-primary"
                    disabled={!archivo || !previsualizacion || previsualizacion.resumen?.importables < 1 || importando || verificando || resultado !== null}
                  >
                    {importando ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2"></span>
                        Importando...
                      </>
                    ) : (
                      <>
                        <i className="bi bi-check2-circle me-2"></i>
                        Confirmar importación
                      </>
                    )}
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div className="modal-backdrop fade show"></div>
    </>
  );
}
