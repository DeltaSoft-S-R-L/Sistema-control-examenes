import React, { useEffect, useState } from "react";
import api from "../../services/api";
import { filtrarMaterias } from "../../utils/filtrarMaterias";

export default function MateriasNuevoDocente({ seleccion, setSeleccion, disabled }) {
  const [carreras, setCarreras] = useState([]);
  const [facultades, setFacultades] = useState([]);
  const [idFacultad, setIdFacultad] = useState("");
  const [materias, setMaterias] = useState([]);
  const [buscarMateria, setBuscarMateria] = useState("");
  const [idCarrera, setIdCarrera] = useState("");
  const [errorCarreras, setErrorCarreras] = useState("");
  const [errorMaterias, setErrorMaterias] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      api.get("/facultades", { signal: controller.signal }),
      api.get("/carreras", { signal: controller.signal }),
    ])
      .then(([respuestaFacultades, respuestaCarreras]) => {
        if (controller.signal.aborted) return;
        setFacultades(respuestaFacultades.data);
        setCarreras(respuestaCarreras.data);
      })
      .catch(() => {
        if (!controller.signal.aborted) setErrorCarreras("No se pudieron cargar las carreras.");
      });
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (!idCarrera) return;

    const controller = new AbortController();
    api.get("/asignaturas", { params: { id_carrera: idCarrera }, signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setMaterias(data);
      })
      .catch(() => {
        if (!controller.signal.aborted) setErrorMaterias("No se pudieron cargar las materias de esta carrera.");
      });
    return () => controller.abort();
  }, [idCarrera]);

  const cambiarCarrera = (id) => {
    setIdCarrera(id);
    setMaterias([]);
    setBuscarMateria("");
    setErrorMaterias("");
  };

  const carrerasVisibles = carreras.filter((carrera) =>
    !idFacultad || String(carrera.id_facultad) === idFacultad
  );
  const materiasFiltradas = filtrarMaterias(materias, buscarMateria);

  const agregarMateria = (event) => {
    const materia = materias.find((item) => String(item.id_asignatura) === event.target.value);
    const carrera = carreras.find((item) => String(item.id_carrera) === idCarrera);
    if (!materia || !carrera) return;

    const asignacion = {
      id_carrera: carrera.id_carrera,
      id_asignatura: materia.id_asignatura,
      carrera: carrera.nombre,
      materia: `${materia.codigo} - ${materia.nombre}`,
    };
    setSeleccion((actual) => actual.some((item) =>
      item.id_carrera === asignacion.id_carrera && item.id_asignatura === asignacion.id_asignatura
    ) ? actual : [...actual, asignacion]);
  };

  return (
    <fieldset className="border rounded-3 p-3 mb-3" disabled={disabled}>
      <legend className="float-none w-auto px-2 fs-6 fw-bold">Materias del docente (opcional)</legend>
      <div className="row g-2">
        <div className="col-md-6">
          <label htmlFor="nuevo-docente-facultad" className="form-label">Facultad</label>
          <select id="nuevo-docente-facultad" className="form-select" value={idFacultad}
            onChange={(event) => {
              setIdFacultad(event.target.value);
              cambiarCarrera("");
            }}>
            <option value="">Todas las facultades</option>
            {facultades.map((facultad) => (
              <option key={facultad.id_facultad} value={facultad.id_facultad}>{facultad.nombre}</option>
            ))}
          </select>
        </div>
        <div className="col-md-6">
          <label htmlFor="nuevo-docente-carrera" className="form-label">Carrera</label>
          <select id="nuevo-docente-carrera" className="form-select" value={idCarrera}
            onChange={(event) => cambiarCarrera(event.target.value)}>
            <option value="">Selecciona una carrera</option>
            {carrerasVisibles.map((carrera) => (
              <option key={carrera.id_carrera} value={carrera.id_carrera}>{carrera.nombre}</option>
            ))}
          </select>
        </div>
        <div className="col-md-6">
          <label htmlFor="nuevo-docente-buscar-materia" className="form-label">Buscar materia</label>
          <input id="nuevo-docente-buscar-materia" type="search" className="form-control"
            placeholder="Nombre o código" value={buscarMateria} disabled={!idCarrera || materias.length === 0}
            onChange={(event) => setBuscarMateria(event.target.value)} />
        </div>
        <div className="col-md-6">
          <label htmlFor="nuevo-docente-materia" className="form-label">Agregar materia</label>
          <select id="nuevo-docente-materia" className="form-select" value="" onChange={agregarMateria}
            disabled={!idCarrera || materiasFiltradas.length === 0}>
            <option value="">{buscarMateria && materiasFiltradas.length === 0 ? "Sin coincidencias" : "Selecciona una materia"}</option>
            {materiasFiltradas.map((materia) => (
              <option key={materia.id_asignatura} value={materia.id_asignatura}
                disabled={seleccion.some((item) =>
                  String(item.id_carrera) === idCarrera && item.id_asignatura === materia.id_asignatura
                )}>
                {materia.codigo} - {materia.nombre}
              </option>
            ))}
          </select>
        </div>
      </div>
      {(errorCarreras || errorMaterias) && <p className="text-danger small mt-2 mb-0" role="alert">{errorCarreras || errorMaterias}</p>}
      {seleccion.length > 0 && (
        <ul className="list-group list-group-flush mt-2">
          {seleccion.map((item) => (
            <li key={`${item.id_carrera}:${item.id_asignatura}`} className="list-group-item px-0 d-flex align-items-center justify-content-between gap-2">
              <span>{item.materia}<span className="d-block small text-muted">{item.carrera}</span></span>
              <button type="button" className="btn btn-sm btn-outline-secondary"
                aria-label={`Quitar ${item.materia} de ${item.carrera}`}
                onClick={() => setSeleccion((actual) => actual.filter((materia) => materia !== item))}>
                Quitar
              </button>
            </li>
          ))}
        </ul>
      )}
    </fieldset>
  );
}
