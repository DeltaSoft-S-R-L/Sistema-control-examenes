import React, { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import EditarUsuarioModal from "../components/usuarios/EditarUsuarioModal";
import NuevoUsuarioModal from "../components/NuevoUsuarioModal";
import ConfirmarRevocarModal from "../components/usuarios/ConfirmarRevocarModal";
import ReenviarConfirmacion from "../components/ReenviarConfirmacion";
import AsignarMateriasModal from "../components/usuarios/AsignarMateriasModal";
import VerMateriasDocenteModal from "../components/usuarios/VerMateriasDocenteModal";

export default function Usuarios() {
  const [usuarios, setUsuarios] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [mensaje, setMensaje] = useState("");

  const [currentPage, setCurrentPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);

  const [usuarioSeleccionado, setUsuarioSeleccionado] = useState(null);
  const [mostrarModal, setMostrarModal] = useState(false);
  const [mostrarNuevoModal, setMostrarNuevoModal] = useState(false);
  const [docenteSeleccionado, setDocenteSeleccionado] = useState(null);
  const [mostrarMateriasModal, setMostrarMateriasModal] = useState(false);
  const [mostrarVerMateriasModal, setMostrarVerMateriasModal] = useState(false);

  const [usuarioARevocar, setUsuarioARevocar] = useState(null);
  const [mostrarRevocarModal, setMostrarRevocarModal] = useState(false);
  const [eliminandoUsuario, setEliminandoUsuario] = useState(null);

  const [buscar, setBuscar] = useState("");
  const [filtroRol, setFiltroRol] = useState("");
  const [rolesDisponibles, setRolesDisponibles] = useState([]);
  const [facultades, setFacultades] = useState([]);
  const [carreras, setCarreras] = useState([]);
  const [asignaturas, setAsignaturas] = useState([]);
  const [idFacultad, setIdFacultad] = useState("");
  const [idCarrera, setIdCarrera] = useState("");
  const [idAsignatura, setIdAsignatura] = useState("");
  const [cargandoCarreras, setCargandoCarreras] = useState(false);
  const [cargandoAsignaturas, setCargandoAsignaturas] = useState(false);

  const [buscarDebounced, setBuscarDebounced] = useState("");
  const solicitudActual = useRef(0);
  const [recargarUsuarios, setRecargarUsuarios] = useState(0);
  const idRolDocente = rolesDisponibles.find((rol) => rol.nombre === "DOCENTE")?.id_rol;
  const filtrandoDocentes = Boolean(idRolDocente) && String(filtroRol) === String(idRolDocente);
  const mostrarFiltrosAcademicos = filtrandoDocentes || rolesDisponibles.some((rol) =>
    rol.nombre === "CONTROL_INGRESO" && String(rol.id_rol) === String(filtroRol)
  );

  const paramsReporteDocentes = new URLSearchParams();
  if (filtrandoDocentes && idFacultad) paramsReporteDocentes.set("id_facultad", idFacultad);
  if (filtrandoDocentes && idCarrera) paramsReporteDocentes.set("id_carrera", idCarrera);
  if (filtrandoDocentes && idAsignatura) paramsReporteDocentes.set("id_asignatura", idAsignatura);
  if (buscar.trim()) paramsReporteDocentes.set("buscar", buscar.trim());
  const filtrosReporteDocentes = paramsReporteDocentes.toString();
  const rutaReporteDocentes = `/reportes/docentes${filtrosReporteDocentes ? `?${filtrosReporteDocentes}` : ""}`;

  useEffect(() => {
    const controller = new AbortController();
    api.get('/roles', { signal: controller.signal })
      .then(({ data }) => setRolesDisponibles(Array.isArray(data) ? data : []))
      .catch(() => {
        if (!controller.signal.aborted) setRolesDisponibles([]);
      });
    return () => controller.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    api.get('/facultades', { signal: controller.signal })
      .then(({ data }) => setFacultades(Array.isArray(data) ? data : []))
      .catch(() => {
        if (!controller.signal.aborted) setFacultades([]);
      });
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (!mostrarFiltrosAcademicos || !idFacultad) {
      setCarreras([]);
      setCargandoCarreras(false);
      return undefined;
    }

    const controller = new AbortController();
    setCargandoCarreras(true);
    api.get('/carreras', { params: { id_facultad: idFacultad }, signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setCarreras(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (!controller.signal.aborted) setCarreras([]);
      })
      .finally(() => {
        if (!controller.signal.aborted) setCargandoCarreras(false);
      });
    return () => controller.abort();
  }, [mostrarFiltrosAcademicos, idFacultad]);

  useEffect(() => {
    if (!mostrarFiltrosAcademicos || !idCarrera) {
      setAsignaturas([]);
      setCargandoAsignaturas(false);
      return undefined;
    }

    const controller = new AbortController();
    setCargandoAsignaturas(true);
    api.get('/asignaturas', { params: { id_carrera: idCarrera }, signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setAsignaturas(Array.isArray(data) ? data : []);
      })
      .catch(() => {
        if (!controller.signal.aborted) setAsignaturas([]);
      })
      .finally(() => {
        if (!controller.signal.aborted) setCargandoAsignaturas(false);
      });
    return () => controller.abort();
  }, [mostrarFiltrosAcademicos, idCarrera]);

  // Espera 300 ms antes de aplicar una búsqueda.
  useEffect(() => {
    const temporizador = setTimeout(() => {
      setBuscarDebounced(buscar.trim());
    }, 300);

    return () => clearTimeout(temporizador);
  }, [buscar]);

  // Obtiene usuarios y descarta respuestas antiguas.
  useEffect(() => {
    const controller = new AbortController();
    const numeroSolicitud = ++solicitudActual.current;

    const cargarUsuarios = async () => {
      setLoading(true);
      setError("");

      try {
        const params = new URLSearchParams({
          page: String(currentPage),
        });

        if (buscarDebounced) {
          params.append("buscar", buscarDebounced);
        }

        if (filtroRol) {
          params.append("rol", filtroRol);
        }
        if (idFacultad) params.append("id_facultad", idFacultad);
        if (idCarrera) params.append("id_carrera", idCarrera);
        if (idAsignatura) params.append("id_asignatura", idAsignatura);

        const response = await api.get(`/usuarios?${params.toString()}`, {
          signal: controller.signal,
        });

        if (numeroSolicitud !== solicitudActual.current) return;

        const data = response.data.data || response.data;

        setUsuarios(Array.isArray(data) ? data : []);
        setTotalPages(response.data.last_page || 1);
      } catch (err) {
        if (
          controller.signal.aborted ||
          numeroSolicitud !== solicitudActual.current
        ) {
          return;
        }

        console.error("Error al cargar usuarios:", err);
        setError(
          err.response?.data?.message ||
            "Error al cargar la lista de usuarios. Verifique su conexión al servidor.",
        );
        setUsuarios([]);
      } finally {
        if (numeroSolicitud === solicitudActual.current) {
          setLoading(false);
        }
      }
    };

    cargarUsuarios();

    return () => {
      controller.abort();
      solicitudActual.current++;
    };
  }, [currentPage, buscarDebounced, filtroRol, idFacultad, idCarrera, idAsignatura, recargarUsuarios]);

  // Actualiza la lista después de registrar un usuario.
  const fetchUsuarios = () => {
    setRecargarUsuarios((anterior) => anterior + 1);
  };

  const abrirEdicion = (usuario) => {
    setUsuarioSeleccionado(usuario);
    setMostrarModal(true);
  };

  const abrirMaterias = (usuario) => {
    setDocenteSeleccionado(usuario);
    setMostrarMateriasModal(true);
  };

  const abrirVerMaterias = (usuario) => {
    setDocenteSeleccionado(usuario);
    setMostrarVerMateriasModal(true);
  };

  const cerrarEdicion = () => {
    setMostrarModal(false);
    setUsuarioSeleccionado(null);
  };

  const abrirRevocacion = (usuario) => {
    setUsuarioARevocar(usuario);
    setMostrarRevocarModal(true);
  };

  const eliminarUsuario = async (usuario) => {
    const nombre = `${usuario.nombre} ${usuario.apellido}`.trim();
    if (!window.confirm(`¿Eliminar la cuenta de ${nombre}? Sus registros históricos se conservarán.`)) return;

    setEliminandoUsuario(usuario.id_usuario);
    setError("");
    try {
      await api.delete(`/usuarios/${usuario.id_usuario}`);
      setMensaje(`Se eliminó la cuenta de ${nombre}.`);
      setCurrentPage(1);
      fetchUsuarios();
      window.setTimeout(() => setMensaje(""), 4000);
    } catch (err) {
      setError(err.response?.data?.message || "No se pudo eliminar el usuario.");
    } finally {
      setEliminandoUsuario(null);
    }
  };

  const handleActualizado = (usuarioActualizado) => {
    setUsuarios((anteriores) =>
      anteriores.map((usuario) =>
        usuario.id_usuario === usuarioActualizado.id_usuario
          ? usuarioActualizado
          : usuario,
      ),
    );

    cerrarEdicion();
    setMensaje("Usuario actualizado correctamente.");

    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const handleRevocadoExito = (usuarioRevocado) => {
    setUsuarios((anteriores) =>
      anteriores.map((u) =>
        u.id_usuario === usuarioRevocado.id_usuario
          ? { ...u, estado: "REVOCADO", is_active: false }
          : u,
      ),
    );
    setMostrarRevocarModal(false);
    setUsuarioARevocar(null);
    setMensaje(
      `Acceso revocado correctamente para ${usuarioRevocado.nombre} ${usuarioRevocado.apellido}.`,
    );

    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const handleNuevoExito = (resultado) => {
    setMostrarNuevoModal(false);
    setMensaje(resultado?.message || "Usuario registrado correctamente.");
    setCurrentPage(1);
    setBuscar("");
    setFiltroRol("");
    setIdFacultad("");
    setIdCarrera("");
    setIdAsignatura("");
    fetchUsuarios();

    window.setTimeout(() => {
      setMensaje("");
    }, 4000);
  };

  const obtenerNombreRol = (usuario) => {
    if (usuario.rol?.nombre) {
      return usuario.rol.nombre;
    }

    if (typeof usuario.rol === "string") {
      return usuario.rol;
    }

    switch (usuario.id_rol) {
      case 1:
        return "ADMINISTRADOR";
      case 2:
        return "DOCENTE";
      case 3:
        return "CONTROL_INGRESO";
      default:
        return "Sin rol";
    }
  };

  const formatearRol = (rol) => {
    switch (rol) {
      case "ADMINISTRADOR":
        return "Administrador";
      case "DOCENTE":
        return "Docente";
      case "CONTROL_INGRESO":
        return "Control de ingreso";
      default:
        return rol;
    }
  };

  return (
    <div className="container-fluid p-4">
      <div className="d-flex justify-content-between align-items-center mb-4">
        <div>
          <h2 className="fw-bold mb-1">Gestión de Usuarios</h2>
          <p className="text-muted mb-0">
            Administración de usuarios con acceso al sistema
          </p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <Link className="btn btn-outline-primary fw-bold px-4" to={rutaReporteDocentes}>
            <i className="bi bi-file-earmark-bar-graph me-2" />Reporte de docentes
          </Link>
          <button
            className="btn btn-primary fw-bold px-4"
            onClick={() => setMostrarNuevoModal(true)}
          >
            Nuevo Usuario
          </button>
        </div>
      </div>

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

      {error && (
        <div className="alert alert-danger py-2" role="alert">
          {error}
        </div>
      )}

      <div className="card shadow-sm border-0 rounded-4 mb-4">
        <div className="card-body">
          <div className="row g-3">
            <div className="col-md-6">
              <input
                type="text"
                className="form-control"
                placeholder="Buscar por nombre, apellido, correo o usuario..."
                aria-label="Buscar usuarios por nombre o apellido"
                value={buscar}
                onChange={(e) => {
                  setBuscar(e.target.value);
                  setCurrentPage(1);
                }}
              />
            </div>
            <div className="col-md-4">
              <select
                className="form-select"
                aria-label="Filtrar por rol"
                value={filtroRol}
                onChange={(e) => {
                  setFiltroRol(e.target.value);
                  setIdFacultad("");
                  setIdCarrera("");
                  setIdAsignatura("");
                  setCurrentPage(1);
                }}
              >
                <option value="">Todos los roles</option>
                {rolesDisponibles.map((rol) => (
                  <option key={rol.id_rol} value={rol.id_rol}>
                    {rol.nombre === "ADMINISTRADOR" ? "Administrador" :
                      rol.nombre === "DOCENTE" ? "Docente" :
                        rol.nombre === "CONTROL_INGRESO" ? "Control de ingreso" : rol.nombre}
                  </option>
                ))}
              </select>
            </div>
            {mostrarFiltrosAcademicos && (
              <>
                <div className="col-12 col-md-4">
                  <label htmlFor="filtro-facultad-docente" className="form-label small fw-semibold">Facultad</label>
                  <select
                    id="filtro-facultad-docente"
                    className="form-select"
                    value={idFacultad}
                    onChange={(event) => {
                      setIdFacultad(event.target.value);
                      setIdCarrera("");
                      setIdAsignatura("");
                      setCurrentPage(1);
                    }}
                  >
                    <option value="">Todas las facultades</option>
                    {facultades.map((facultad) => (
                      <option key={facultad.id_facultad} value={facultad.id_facultad}>{facultad.nombre}</option>
                    ))}
                  </select>
                </div>
                <div className="col-12 col-md-4">
                  <label htmlFor="filtro-carrera-docente" className="form-label small fw-semibold">Carrera</label>
                  <select
                    id="filtro-carrera-docente"
                    className="form-select"
                    value={idCarrera}
                    disabled={!idFacultad || cargandoCarreras}
                    onChange={(event) => {
                      setIdCarrera(event.target.value);
                      setIdAsignatura("");
                      setCurrentPage(1);
                    }}
                  >
                    <option value="">Todas las carreras</option>
                    {carreras.map((carrera) => (
                      <option key={carrera.id_carrera} value={carrera.id_carrera}>{carrera.nombre}</option>
                    ))}
                  </select>
                </div>
                <div className="col-12 col-md-4">
                  <label htmlFor="filtro-asignatura-docente" className="form-label small fw-semibold">Asignatura</label>
                  <select
                    id="filtro-asignatura-docente"
                    className="form-select"
                    value={idAsignatura}
                    disabled={!idCarrera || cargandoAsignaturas}
                    onChange={(event) => {
                      setIdAsignatura(event.target.value);
                      setCurrentPage(1);
                    }}
                  >
                    <option value="">Todas las asignaturas</option>
                    {asignaturas.map((asignatura) => (
                      <option key={asignatura.id_asignatura} value={asignatura.id_asignatura}>
                        {asignatura.codigo} - {asignatura.nombre}
                      </option>
                    ))}
                  </select>
                </div>
              </>
            )}
          </div>
        </div>
      </div>

      <div className="card shadow-sm border-0 rounded-4">
        <div className="card-header bg-white border-0 px-4 pt-4 pb-3">
          <div className="d-flex justify-content-between align-items-center">
            <div>
              <h5 className="fw-bold mb-1">Usuarios registrados</h5>
              <p className="text-muted small mb-0">
                Usuarios autorizados para acceder al sistema
              </p>
            </div>

            {!loading && !error && (
              <span className="badge text-bg-light border">
                {usuarios.length}{" "}
                {usuarios.length === 1 ? "usuario" : "usuarios"}
              </span>
            )}
          </div>
        </div>

        <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  <th className="px-4 py-3">Nombre</th>
                  <th className="py-3">Correo</th>
                  <th className="py-3">Usuario</th>
                  <th className="py-3">Rol</th>
                  <th className="py-3">Estado</th>
                  <th className="px-4 py-3 text-end">Acciones</th>
                </tr>
              </thead>

              <tbody>
                {loading ? (
                  <tr>
                    <td colSpan="6" className="text-center py-5">
                      <div
                        className="spinner-border text-primary"
                        role="status"
                      >
                        <span className="visually-hidden">Cargando...</span>
                      </div>
                    </td>
                  </tr>
                ) : usuarios.length === 0 ? (
                  <tr>
                    <td colSpan="6" className="text-center py-5 text-muted">
                      No se encontraron usuarios que coincidan con los criterios
                      de búsqueda.
                    </td>
                  </tr>
                ) : (
                  usuarios.map((usuario) => {
                    const rol = obtenerNombreRol(usuario);

                    return (
                      <tr key={usuario.id_usuario}>
                        <td className="px-4">
                          <div className="fw-semibold">
                            {usuario.nombre} {usuario.apellido}
                          </div>
                        </td>

                        <td className="text-muted">{usuario.correo}</td>

                        <td>{usuario.username}</td>

                        <td>
                          <span className="badge bg-primary-subtle text-primary">
                            {formatearRol(rol)}
                          </span>
                        </td>

                        <td>
                          <span
                            className={`badge ${
                              usuario.estado?.toLowerCase() === "activo"
                                ? "bg-success"
                                : "bg-secondary"
                            }`}
                          >
                            {usuario.estado?.toLowerCase() === "activo"
                              ? "Activo"
                              : "Revocado"}
                          </span>
                        </td>

                        <td className="px-4 text-end">
                          <div className="d-inline-grid gap-1" role="group" aria-label="Acciones del usuario"
                            style={{ gridTemplateColumns: "repeat(5, 2rem)", gridAutoRows: "2rem" }}>
                            {rol === "DOCENTE" && (
                              <>
                                <button
                                  type="button"
                                  className="btn btn-sm btn-outline-info d-grid p-0"
                                  style={{ gridColumn: 1, gridRow: 1, placeItems: "center" }}
                                  aria-label="Ver"
                                  onClick={() => abrirVerMaterias(usuario)}
                                  title="Ver materias asignadas"
                                >
                                  <i className="bi bi-eye" aria-hidden="true" />
                                </button>

                                <button
                                  type="button"
                                  className="btn btn-sm btn-outline-success d-grid p-0"
                                  style={{ gridColumn: 2, gridRow: 1, placeItems: "center" }}
                                  aria-label="Materias"
                                  onClick={() => abrirMaterias(usuario)}
                                  title="Asignar materias"
                                >
                                  <i className="bi bi-book" aria-hidden="true" />
                                </button>
                              </>
                            )}

                            <button
                              type="button"
                              className="btn btn-sm btn-outline-primary d-grid p-0"
                              style={{ gridColumn: 3, gridRow: 1, placeItems: "center" }}
                              aria-label="Editar"
                              onClick={() => abrirEdicion(usuario)}
                              title="Editar usuario"
                            >
                              <i className="bi bi-pencil-square" aria-hidden="true" />
                            </button>

                            {usuario.estado?.toLowerCase() === "activo" && (
                              <ReenviarConfirmacion idUsuario={usuario.id_usuario} />
                            )}

                            {usuario.estado?.toLowerCase() === "activo" && (
                              <button
                                type="button"
                                className="btn btn-sm btn-outline-danger d-grid p-0"
                                style={{ gridColumn: 4, gridRow: 1, placeItems: "center" }}
                                aria-label="Revocar acceso"
                                onClick={() => abrirRevocacion(usuario)}
                                title="Revocar acceso de la cuenta"
                              >
                                <i className="bi bi-person-x-fill" aria-hidden="true" />
                              </button>
                            )}

                            <button
                              type="button"
                              className="btn btn-sm btn-outline-danger d-grid p-0"
                              style={{ gridColumn: 5, gridRow: 1, placeItems: "center" }}
                              aria-label="Eliminar"
                              onClick={() => eliminarUsuario(usuario)}
                              disabled={eliminandoUsuario === usuario.id_usuario}
                              title="Eliminar cuenta"
                            >
                              {eliminandoUsuario === usuario.id_usuario ? (
                                <span className="spinner-border spinner-border-sm" role="status" aria-label="Eliminando" />
                              ) : <i className="bi bi-trash" aria-hidden="true" />}
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>

        {!loading && totalPages > 1 && (
          <div className="card-footer bg-white border-0 py-3">
            <nav aria-label="Navegación de páginas de usuarios">
              <ul className="pagination justify-content-center mb-0">
                <li
                  className={`page-item ${currentPage === 1 ? "disabled" : ""}`}
                >
                  <button
                    className="page-link"
                    onClick={() => setCurrentPage((pagina) => pagina - 1)}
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
                  className={`page-item ${
                    currentPage === totalPages ? "disabled" : ""
                  }`}
                >
                  <button
                    className="page-link"
                    onClick={() => setCurrentPage((pagina) => pagina + 1)}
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

      <EditarUsuarioModal
        mostrar={mostrarModal}
        usuario={usuarioSeleccionado}
        onCerrar={cerrarEdicion}
        onActualizado={handleActualizado}
      />

      <NuevoUsuarioModal
        isOpen={mostrarNuevoModal}
        onClose={() => setMostrarNuevoModal(false)}
        onSuccess={handleNuevoExito}
      />

      <ConfirmarRevocarModal
        isOpen={mostrarRevocarModal}
        usuario={usuarioARevocar}
        onClose={() => {
          setMostrarRevocarModal(false);
          setUsuarioARevocar(null);
        }}
        onSuccess={handleRevocadoExito}
      />

      <AsignarMateriasModal
        mostrar={mostrarMateriasModal}
        docente={docenteSeleccionado}
        onCerrar={() => {
          setMostrarMateriasModal(false);
          setDocenteSeleccionado(null);
        }}
      />

      <VerMateriasDocenteModal
        mostrar={mostrarVerMateriasModal}
        docente={docenteSeleccionado}
        onCerrar={() => {
          setMostrarVerMateriasModal(false);
          setDocenteSeleccionado(null);
        }}
      />
    </div>
  );
}
