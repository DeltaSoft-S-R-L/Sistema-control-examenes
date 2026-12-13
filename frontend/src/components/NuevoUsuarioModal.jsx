import React, { useEffect, useState } from "react";
import api from "../services/api";
import MateriasNuevoDocente from "./usuarios/MateriasNuevoDocente";

export default function NuevoUsuarioModal({ isOpen, onClose, onSuccess }) {
  const [formData, setFormData] = useState({
    username: "",
    correo: "",
    nombre: "",
    apellido: "",
    id_rol: "",
    estado: "ACTIVO",
    password: "",
  });
  const [error, setError] = useState(null);
  const [errorCorreo, setErrorCorreo] = useState("");
  const [loading, setLoading] = useState(false);
  const [roles, setRoles] = useState([]);
  const [cargandoRoles, setCargandoRoles] = useState(false);
  const [errorRoles, setErrorRoles] = useState("");
  const [materias, setMaterias] = useState([]);
  const esDocente = roles.some((rol) => rol.nombre === "DOCENTE" && String(rol.id_rol) === formData.id_rol);

  useEffect(() => {
    if (!isOpen) setMaterias([]);
  }, [isOpen]);

  useEffect(() => {
    if (!isOpen) return undefined;

    const controller = new AbortController();
    const cargarRoles = async () => {
      setCargandoRoles(true);
      setErrorRoles("");
      try {
        const respuesta = await api.get("/roles", { signal: controller.signal });
        setRoles(Array.isArray(respuesta.data) ? respuesta.data : respuesta.data?.data || []);
      } catch (err) {
        if (!controller.signal.aborted) {
          setRoles([]);
          setErrorRoles(err.response?.data?.message || "No se pudieron cargar los roles.");
        }
      } finally {
        if (!controller.signal.aborted) setCargandoRoles(false);
      }
    };

    cargarRoles();
    return () => controller.abort();
  }, [isOpen]);

  const handleChange = (e) => {
    const { name, value } = e.target;
    if (name === "id_rol") setMaterias([]);

    setFormData((prev) => ({
      ...prev,
      [name]: value,
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError(null);
    setErrorCorreo("");

    const correo = formData.correo.trim();
    const formatoCorreo = /^[^@\s]+@(umss\.edu\.bo|gmail\.com)$/i;
    if (!formatoCorreo.test(correo)) {
      setErrorCorreo("El correo debe ser institucional de la UMSS (@umss.edu.bo) o un correo de Gmail (@gmail.com).");
      return;
    }
    setLoading(true);

    try {
      const payload = { ...formData, correo };
      if (esDocente && materias.length > 0) {
        payload.materias = materias.map(({ id_carrera, id_asignatura }) => ({ id_carrera, id_asignatura }));
      }
      const { data } = await api.post("/usuarios", payload);

      // Clear all account fields after the server accepts the creation.
      setFormData({
        username: "",
        correo: "",
        nombre: "",
        apellido: "",
        id_rol: "",
        estado: "ACTIVO",
        password: "",
      });

      if (onSuccess) onSuccess(data);
      if (onClose) onClose();
    } catch (err) {
      setError(
        Object.values(err.response?.data?.errors || {}).flat()[0] ||
          err.response?.data?.message ||
          "Error al registrar el usuario. Verifique los datos ingresados.",
      );
    } finally {
      setLoading(false);
    }
  };

  if (!isOpen) return null;

  return (
    <div
      className="modal fade show d-block"
      tabIndex="-1"
      style={{ backgroundColor: "rgba(0,0,0,0.5)" }}
    >
      <div className={`modal-dialog modal-dialog-centered modal-dialog-scrollable${esDocente ? " modal-lg" : ""}`}>
        <div className="modal-content border-0 rounded-4 shadow-lg">
          <div className="modal-header bg-light rounded-top-4">
            <h5 className="modal-title fw-bold">Nuevo Usuario</h5>
            <button
              type="button"
              className="btn-close"
              onClick={onClose}
              disabled={loading}
            ></button>
          </div>
          <div className="modal-body p-4">
            {error && (
              <div className="alert alert-danger py-2" role="alert">
                {error}
              </div>
            )}
            <form id="addUserForm" onSubmit={handleSubmit}>
              {/* FILA 1: Username y Correo */}
              <div className="row">
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold">
                    Username (Código)
                  </label>
                  <input
                    type="text"
                    className="form-control bg-light"
                    name="username"
                    value={formData.username}
                    onChange={handleChange}
                    required
                    autoFocus
                  />
                </div>
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold">
                    Correo electrónico
                  </label>
                  <input
                    type="email"
                    className={`form-control bg-light ${errorCorreo ? "is-invalid" : ""}`}
                    name="correo"
                    value={formData.correo}
                    onChange={(e) => {
                      handleChange(e);
                      setErrorCorreo("");
                    }}
                    maxLength={150}
                    required
                  />
                  {errorCorreo && <div className="invalid-feedback">{errorCorreo}</div>}
                </div>
              </div>
              <div className="mb-3">
                <label className="form-label small fw-bold" htmlFor="nuevo-usuario-password">
                  Contraseña inicial
                </label>
                <input
                  id="nuevo-usuario-password"
                  type="password"
                  className="form-control bg-light"
                  name="password"
                  value={formData.password}
                  onChange={handleChange}
                  minLength={8}
                  required
                  autoComplete="new-password"
                />
                <div className="form-text">Debe tener al menos 8 caracteres, incluir letras y números.</div>
              </div>

              {/* FILA 2: Nombre y Apellido */}
              <div className="row">
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold">Nombre(s)</label>
                  <input
                    type="text"
                    className="form-control bg-light"
                    name="nombre"
                    value={formData.nombre}
                    onChange={handleChange}
                    required
                  />
                </div>
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold">
                    Apellido(s)
                  </label>
                  <input
                    type="text"
                    className="form-control bg-light"
                    name="apellido"
                    value={formData.apellido}
                    onChange={handleChange}
                    required
                  />
                </div>
              </div>

              {/* FILA 3: Rol */}
              <div className="row">
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold" htmlFor="nuevo-usuario-rol">Rol</label>
                  <select
                    id="nuevo-usuario-rol"
                    className="form-select bg-light"
                    name="id_rol"
                    value={formData.id_rol}
                    onChange={handleChange}
                    required
                    disabled={cargandoRoles || roles.length === 0}
                  >
                    <option value="">{cargandoRoles ? "Cargando roles..." : "Seleccione..."}</option>
                    {roles.map((rol) => (
                      <option key={rol.id_rol} value={rol.id_rol}>
                        {{ ADMINISTRADOR: "Administrador", DOCENTE: "Docente", CONTROL_INGRESO: "Personal de control" }[rol.nombre] || rol.nombre}
                      </option>
                    ))}
                  </select>
                  {errorRoles && <div className="form-text text-danger" role="alert">{errorRoles}</div>}
                </div>
              </div>

              {esDocente && (
                <MateriasNuevoDocente seleccion={materias} setSeleccion={setMaterias} disabled={loading} />
              )}

              {/* FILA 4: Estado */}
              <div className="row">
                <div className="col-md-6 mb-3">
                  <label className="form-label small fw-bold">Estado</label>
                  <select
                    className="form-select bg-light"
                    name="estado"
                    value={formData.estado}
                    onChange={handleChange}
                    required
                  >
                    <option value="ACTIVO">Activo</option>
                    <option value="REVOCADO">Revocado</option>
                  </select>
                </div>
              </div>
            </form>
          </div>
          <div className="modal-footer bg-light rounded-bottom-4 border-top-0">
            <button
              type="button"
              className="btn btn-outline-secondary fw-bold px-4"
              onClick={onClose}
              disabled={loading}
            >
              Cancelar
            </button>
            <button
              type="submit"
              form="addUserForm"
              className="btn btn-primary fw-bold px-4"
              disabled={loading}
            >
              {loading ? "Guardando..." : "Guardar"}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
