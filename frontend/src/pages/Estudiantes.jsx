import React, { useEffect, useState } from "react";
import useMateriaEnRuta from "../utils/useMateriaEnRuta";
import api from "../services/api";
import ImportarEstudiantesModal from "../components/estudiantes/ImportarEstudiantesModal";
import EditarEstudianteModal from "../components/estudiantes/EditarEstudianteModal";
import ReenviarConfirmacion from "../components/ReenviarConfirmacion";
import NuevoEstudianteModal from "../components/estudiantes/NuevoEstudianteModal";

export default function Estudiantes() {
  const usuario = JSON.parse(localStorage.getItem("usuario") || "{}");
  const esAdministrador =
    String(usuario.rol || "").toUpperCase() === "ADMINISTRADOR";

  const esDocente = String(usuario.rol || "").toUpperCase() === "DOCENTE";

  const [estudiantes, setEstudiantes] = useState([]);
  const solicitudEstudiantes = React.useRef(0);
  const [totalEstudiantes, setTotalEstudiantes] = useState(0);
  const [loading, setLoading] = useState(true);
  const [materiasDocente, setMateriasDocente] = useState([]);
  const [materiaAdmin, setMateriaSeleccionada] = useState("");
  const [materiaDocente, cambiarMateriaDocente] = useMateriaEnRuta(materiasDocente, !esAdministrador);
  const materiaSeleccionada = esAdministrador ? materiaAdmin : materiaDocente;
  const [facultades, setFacultades] = useState([]);
  const [facultadSeleccionada, setFacultadSeleccionada] = useState("");
  const [carreras, setCarreras] = useState([]);
  const [asignaturas, setAsignaturas] = useState([]);
  const [carreraSeleccionada, setCarreraSeleccionada] = useState("");
  const [estadoSeleccionado, setEstadoSeleccionado] = useState("");
  const [cargandoMaterias, setCargandoMaterias] = useState(!esAdministrador && Boolean(usuario.id));
  const [buscar, setBuscar] = useState("");
  const [currentPage, setCurrentPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);

  const [mostrarModal, setMostrarModal] = useState(false);
  const [mostrarNuevoModal, setMostrarNuevoModal] = useState(false);

  const [mostrarEditarModal, setMostrarEditarModal] = useState(false);
  const [estudianteSeleccionado, setEstudianteSeleccionado] = useState(null);

  const [mensaje, setMensaje] = useState("");
  const [errorReenvio, setErrorReenvio] = useState("");
  const [errorMaterias, setErrorMaterias] = useState("");
  const [materiaConsultada, setMateriaConsultada] = useState("");
  const cargandoListado = loading || (!esAdministrador && (cargandoMaterias || (Boolean(materiaDocente) && materiaConsultada !== materiaDocente)));

  useEffect(() => {
    if (esAdministrador || !usuario.id) return;

    let vigente = true;

    const cargarMaterias = async () => {
      try {
        setCargandoMaterias(true);

        const respuesta = await api.get("/docente/mis-materias");

        if (vigente) {
          setMateriasDocente(respuesta.data.materias || []);
        }
      } catch (error) {
        console.error("Error al cargar materias:", error);

        if (vigente) {
          setMateriasDocente([]);
          setErrorMaterias("No se pudieron cargar las materias asignadas.");
        }
      } finally {
        if (vigente) {
          setCargandoMaterias(false);
        }
      }
    };

    cargarMaterias();

    return () => {
      vigente = false;
    };
  }, [esAdministrador, usuario.id]);

  useEffect(() => {
    if (!esAdministrador) return;

    const controller = new AbortController();
    Promise.all([
      api.get("/facultades", { signal: controller.signal }),
      api.get("/carreras", { signal: controller.signal }),
    ]).then(([respuestaFacultades, respuestaCarreras]) => {
      if (controller.signal.aborted) return;
      setFacultades(respuestaFacultades.data);
      setCarreras(respuestaCarreras.data);
    }).catch((error) => {
      if (!controller.signal.aborted) console.error("Error al cargar los filtros:", error);
    });

    return () => controller.abort();
  }, [esAdministrador]);

  useEffect(() => {
    if (!esAdministrador) return;

    const controller = new AbortController();
    setAsignaturas([]);
    const params = carreraSeleccionada ? { id_carrera: carreraSeleccionada } : {};
    api.get("/asignaturas", { params, signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setAsignaturas(data);
      }).catch((error) => {
        if (!controller.signal.aborted) console.error("Error al cargar las materias:", error);
      });
    return () => controller.abort();
  }, [esAdministrador, carreraSeleccionada]);

  const fetchEstudiantes = async (search = "", page = 1) => {
    if (!esAdministrador && !materiaDocente) return;
    const solicitud = ++solicitudEstudiantes.current;
    try {
      setLoading(true);

      const params = { page };
      if (search) params.buscar = search;

      if (materiaSeleccionada) params.id_asignatura = materiaSeleccionada;
      if (esAdministrador && facultadSeleccionada) params.id_facultad = facultadSeleccionada;
      if (esAdministrador && carreraSeleccionada) params.id_carrera = carreraSeleccionada;
      if (esAdministrador && estadoSeleccionado) params.estado = estadoSeleccionado;

      const res = await api.get("/estudiantes", { params });
      if (solicitud !== solicitudEstudiantes.current) return;

      const datos = res.data.data || res.data || [];

      setEstudiantes(datos);
      setTotalEstudiantes(res.data.total ?? datos.length);
      setTotalPages(res.data.last_page ?? 1);
    } catch (err) {
      if (solicitud !== solicitudEstudiantes.current) return;
      console.error("Error al obtener estudiantes:", err);
      setEstudiantes([]);
      setTotalEstudiantes(0);
      setTotalPages(1);
    } finally {
      if (solicitud === solicitudEstudiantes.current) {
        setMateriaConsultada(materiaSeleccionada);
        setLoading(false);
      }
    }
  };

  useEffect(() => {
    if (!esAdministrador && !materiaDocente) {
      setLoading(false);
      setEstudiantes([]);
      setTotalEstudiantes(0);
      setTotalPages(1);
      return undefined;
    }
    fetchEstudiantes(buscar, currentPage);
    return () => { solicitudEstudiantes.current += 1; };
  }, [currentPage, materiaSeleccionada, facultadSeleccionada, carreraSeleccionada, estadoSeleccionado, esAdministrador]);

  const handleSearch = (e) => {
    e.preventDefault();
    setCurrentPage(1);
    fetchEstudiantes(buscar, 1);
  };

  const limpiarBusqueda = () => {
    setBuscar("");
    setCurrentPage(1);
    fetchEstudiantes("", 1);
  };

  const handleImportado = (resultado) => {
    setMensaje(
      `${resultado.importados} ${
        resultado.importados === 1
          ? "estudiante importado"
          : "estudiantes importados"
      } correctamente.`,
    );

    fetchEstudiantes(buscar, currentPage);

    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const handleRegistrado = () => {
    setMensaje("Estudiante registrado correctamente.");
    fetchEstudiantes(buscar, currentPage);
    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const abrirEditar = (estudiante) => {
    setEstudianteSeleccionado(estudiante);
    setMostrarEditarModal(true);
  };

  const cerrarEditar = () => {
    setMostrarEditarModal(false);
    setEstudianteSeleccionado(null);
  };

  const handleActualizado = () => {
    setMensaje("Estudiante actualizado correctamente.");

    fetchEstudiantes(buscar, currentPage);

    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const obtenerClaseEstado = (estado) => {
    switch (estado?.toUpperCase()) {
      case "ACTIVO":
        return "bg-success";

      case "INACTIVO":
        return "bg-secondary";

      default:
        return "bg-secondary";
    }
  };

  return (
    <div>
      {/* Encabezado */}
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h2 className="fw-bold mb-1">Estudiantes</h2>

          <p className="text-muted mb-0">
            Directorio de estudiantes habilitados para rendir exámenes
          </p>
        </div>

        <div className="d-flex gap-2">
          {esAdministrador && (
            <button
              type="button"
              className="btn btn-primary"
              onClick={() => setMostrarNuevoModal(true)}
            >
              <i className="bi bi-person-plus me-2"></i>
              Nuevo estudiante
            </button>
          )}

          {esDocente && (
            <button
              type="button"
              className="btn btn-outline-primary"
              onClick={() => setMostrarModal(true)}
            >
              <i className="bi bi-upload me-2"></i>
              Importar CSV
            </button>
          )}
        </div>
      </div>

      {/* Mensaje de éxito */}
      {mensaje && (
        <div
          className="alert alert-success alert-dismissible fade show"
          role="alert"
        >
          <i className="bi bi-check-circle-fill me-2"></i>

          {mensaje}

          <button
            type="button"
            className="btn-close"
            onClick={() => setMensaje("")}
            aria-label="Cerrar"
          ></button>
        </div>
      )}

      {errorReenvio && (
        <div className="alert alert-danger alert-dismissible" role="alert">
          {errorReenvio}
          <button type="button" className="btn-close" onClick={() => setErrorReenvio("")} aria-label="Cerrar error de reenvío" />
        </div>
      )}

      {/* Buscador */}
      <div className="card border-0 shadow-sm rounded-3 mb-4">
        <div className="card-body">
          <form onSubmit={handleSearch} className="row g-2 align-items-center">
            <div className="col-12 col-lg-6">
              <div className="input-group">
                <span className="input-group-text bg-light">
                  <i className="bi bi-search"></i>
                </span>

                <input
                  type="text"
                  className="form-control"
                  placeholder="Buscar por nombre, CI, código o correo..."
                  value={buscar}
                  onChange={(e) => setBuscar(e.target.value)}
                />
              </div>
            </div>

            <div className="col-auto">
              <button type="submit" className="btn btn-primary">
                Buscar
              </button>
            </div>

            {buscar && (
              <div className="col-auto">
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  onClick={limpiarBusqueda}
                >
                  Limpiar
                </button>
              </div>
            )}
          </form>
          {esAdministrador && (
            <div className="row g-2 mt-2">
              <div className="col-12 col-md-3">
                <label htmlFor="filtro-facultad-estudiante" className="form-label">Facultad</label>
                <select id="filtro-facultad-estudiante" className="form-select" value={facultadSeleccionada}
                  onChange={(e) => {
                    setFacultadSeleccionada(e.target.value);
                    setCarreraSeleccionada("");
                    setMateriaSeleccionada("");
                    setCurrentPage(1);
                  }}>
                  <option value="">Todas las facultades</option>
                  {facultades.map((facultad) => (
                    <option key={facultad.id_facultad} value={facultad.id_facultad}>{facultad.nombre}</option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-3">
                <label htmlFor="filtro-carrera-estudiante" className="form-label">Carrera</label>
                <select id="filtro-carrera-estudiante" className="form-select" value={carreraSeleccionada}
                  onChange={(e) => { setCarreraSeleccionada(e.target.value); setMateriaSeleccionada(""); setCurrentPage(1); }}>
                  <option value="">Todas las carreras</option>
                  {carreras.filter((carrera) =>
                    !facultadSeleccionada || String(carrera.id_facultad) === facultadSeleccionada
                  ).map((carrera) => (
                    <option key={carrera.id_carrera} value={carrera.id_carrera}>{carrera.nombre}</option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-3">
                <label htmlFor="filtro-asignatura-estudiante" className="form-label">Materia</label>
                <select id="filtro-asignatura-estudiante" className="form-select" value={materiaSeleccionada}
                  onChange={(e) => { setMateriaSeleccionada(e.target.value); setCurrentPage(1); }}>
                  <option value="">Todas las materias</option>
                  {asignaturas.map((asignatura) => (
                    <option key={asignatura.id_asignatura} value={asignatura.id_asignatura}>
                      {asignatura.codigo} - {asignatura.nombre}
                    </option>
                  ))}
                </select>
              </div>
              <div className="col-12 col-md-3">
                <label htmlFor="filtro-estado-estudiante" className="form-label">Estado</label>
                <select id="filtro-estado-estudiante" className="form-select" value={estadoSeleccionado}
                  onChange={(e) => { setEstadoSeleccionado(e.target.value); setCurrentPage(1); }}>
                  <option value="">Todos los estados</option>
                  <option value="ACTIVO">Activo</option>
                  <option value="INACTIVO">Inactivo</option>
                </select>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Tabla */}
      <div className="card border-0 shadow-sm rounded-3">
        <div className="card-header bg-white border-0 px-4 pt-4 pb-3">
          <div className="d-flex justify-content-between align-items-center">
            <div>
              <h5 className="fw-bold mb-1">Estudiantes registrados</h5>

              <p className="text-muted small mb-0">
                Información de estudiantes disponibles en el sistema
              </p>

              {!esAdministrador && (
                <div className="mt-3">
                  <label
                    htmlFor="filtro-materia"
                    className="form-label small fw-semibold"
                  >
                    Filtrar por materia
                  </label>

                  <select
                    id="filtro-materia"
                    className="form-select"
                    value={materiaSeleccionada}
                    disabled={!materiaDocente}
                    onChange={(e) => {
                      cambiarMateriaDocente(e.target.value);
                      setCurrentPage(1);
                    }}
                  >
                    {!materiaDocente && <option value="">{cargandoMaterias ? "Cargando materias…" : "Sin materias disponibles"}</option>}

                    {materiasDocente.map((materia) => (
                      <option
                        key={materia.id_asignatura}
                        value={materia.id_asignatura}
                      >
                        {materia.codigo} - {materia.asignatura}
                      </option>
                    ))}
                  </select>
                  {!cargandoMaterias && !materiaDocente && (
                    <div className={errorMaterias ? "alert alert-danger mt-2" : "alert alert-info mt-2"}
                      role={errorMaterias ? "alert" : "status"}>
                      {errorMaterias || "No tienes materias asignadas"}
                    </div>
                  )}
                </div>
              )}
            </div>

            {!cargandoListado && (
              <span className="badge text-bg-light border">
                {totalEstudiantes}{" "}
                {totalEstudiantes === 1 ? "estudiante" : "estudiantes"}
              </span>
            )}
          </div>
        </div>

        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  <th className="ps-4">Código</th>
                  <th>CI</th>
                  <th>Nombre completo</th>
                  <th>Carrera</th>
                  <th>Materias</th>
                  <th>Correo</th>
                  <th>Estado</th>
                  <th className="text-center">Acciones</th>
                </tr>
              </thead>

              <tbody>
                {cargandoListado ? (
                  <tr>
                    <td colSpan={8} className="text-center py-5">
                      <div className="spinner-border spinner-border-sm text-primary me-2"></div>
                      Cargando estudiantes...
                    </td>
                  </tr>
                ) : estudiantes.length === 0 ? (
                  <tr>
                    <td colSpan="8" className="text-center py-5">
                      <div
                        className="bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3"
                        style={{
                          width: "48px",
                          height: "48px",
                        }}
                      >
                        <i className="bi bi-people fs-5"></i>
                      </div>

                      <h6 className="fw-semibold">
                        No se encontraron estudiantes
                      </h6>

                      <p className="text-muted small mb-0">
                        Cambia los criterios de búsqueda para ver más resultados.
                      </p>
                    </td>
                  </tr>
                ) : (
                  estudiantes.map((est) => (
                    <tr key={est.id_estudiante}>
                      <td className="ps-4 fw-semibold text-primary">
                        {est.codigo_universitario}
                      </td>

                      <td>{est.ci}</td>

                      <td>
                        <div className="fw-semibold">
                          {est.nombre} {est.apellido}
                        </div>
                      </td>
                      <td>
                        {est.carrera ? (
                          <span>
                            {est.carrera.codigo} - {est.carrera.nombre}
                          </span>
                        ) : (
                          <span className="text-muted">-</span>
                        )}
                      </td>

                      <td>
                        {est.asignaturas?.length > 0 ? (
                          <div className="d-flex flex-wrap gap-1">
                            {est.asignaturas.map((asignatura) => (
                              <span
                                key={asignatura.id_asignatura}
                                className="badge text-bg-light border"
                              >
                                {asignatura.codigo} - {asignatura.nombre}
                              </span>
                            ))}
                          </div>
                        ) : (
                          <span className="text-muted">-</span>
                        )}
                      </td>
                      <td className="text-muted">{est.correo || "-"}</td>

                      <td>
                        <span
                          className={`badge ${obtenerClaseEstado(est.estado)}`}
                        >
                          {est.estado || "Sin estado"}
                        </span>
                      </td>

                      <td className="text-center">
                        {esAdministrador ? (
                          <div className="d-inline-flex flex-wrap align-items-center gap-2 justify-content-center">
                            <button
                              type="button"
                              className="btn btn-sm btn-outline-primary"
                              onClick={() => abrirEditar(est)}
                              title="Editar estudiante"
                            >
                              <i className="bi bi-pencil-square me-1"></i>
                              Editar
                            </button>
                            {est.usuario?.id_usuario && est.estado === "ACTIVO" && (
                              <ReenviarConfirmacion idUsuario={est.usuario.id_usuario} onExito={setMensaje} onError={setErrorReenvio} />
                            )}
                          </div>
                        ) : (
                          <span className="text-muted small">
                            Solo consulta
                          </span>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>

        {!cargandoListado && totalPages > 1 && (
          <div className="card-footer bg-white border-0 py-3">
            <nav aria-label="Navegación de páginas de estudiantes">
              <ul className="pagination justify-content-center mb-0">
                <li
                  className={`page-item ${currentPage === 1 ? "disabled" : ""}`}
                >
                  <button
                    className="page-link"
                    onClick={() => setCurrentPage((p) => p - 1)}
                    disabled={currentPage === 1}
                  >
                    Anterior
                  </button>
                </li>
                <li className="page-item disabled">
                  <span className="page-link text-muted">
                    Página {currentPage} de {totalPages}
                  </span>
                </li>
                <li
                  className={`page-item ${currentPage === totalPages ? "disabled" : ""}`}
                >
                  <button
                    className="page-link"
                    onClick={() => setCurrentPage((p) => p + 1)}
                    disabled={currentPage === totalPages}
                  >
                    Siguiente
                  </button>
                </li>
              </ul>
            </nav>
          </div>
        )}
      </div>

      {esDocente && (
        <ImportarEstudiantesModal
          mostrar={mostrarModal}
          onCerrar={() => setMostrarModal(false)}
          onImportado={handleImportado}
          esDocente
          materias={materiasDocente}
          cargandoMaterias={cargandoMaterias}
        />
      )}

      {/* Modal para editar estudiantes */}
      <EditarEstudianteModal
        mostrar={mostrarEditarModal}
        estudiante={estudianteSeleccionado}
        onCerrar={cerrarEditar}
        onActualizado={handleActualizado}
      />

      {/* Modal para registrar estudiante individual */}
      <NuevoEstudianteModal
        mostrar={mostrarNuevoModal}
        onCerrar={() => setMostrarNuevoModal(false)}
        onRegistrado={handleRegistrado}
      />
    </div>
  );
}
