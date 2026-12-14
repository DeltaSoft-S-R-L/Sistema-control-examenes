import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import { getRol, getUsuario, ROLES } from '../utils/auth';
import useMateriaEnRuta from '../utils/useMateriaEnRuta';

function obtenerTotal(response) {
  const data = response?.data;

  if (typeof data?.total === 'number') {
    return data.total;
  }

  if (Array.isArray(data)) {
    return data.length;
  }

  if (Array.isArray(data?.data)) {
    return data.data.length;
  }

  return 0;
}

export default function Dashboard() {
  const rol = getRol();
  const usuario = getUsuario();
  const esDocente = rol === ROLES.DOCENTE;
  const [materias, setMaterias] = useState([]);
  const [idMateria, setIdMateria] = useMateriaEnRuta(materias, esDocente);
  const [estadoMaterias, setEstadoMaterias] = useState('cargando');
  const [materiaConsultada, setMateriaConsultada] = useState('');
  const [errorResumen, setErrorResumen] = useState(false);
  const materiaActiva = materias.find((materia) => String(materia.id_asignatura) === idMateria);
  const nombreMateria = materiaActiva?.nombre || materiaActiva?.asignatura;
  const conMateria = (ruta) => `${ruta}?id_asignatura=${idMateria}`;

  const [stats, setStats] = useState({
    usuarios: 0,
    examenes: 0,
    estudiantes: 0,
    ambientes: 0,
    ingresos: 0,
    incidencias: 0,
  });

  const [loading, setLoading] = useState(true);

  useEffect(() => {
    if (!esDocente) return undefined;
    const controller = new AbortController();
    api.get('/docente/mis-materias', { signal: controller.signal })
      .then(({ data }) => {
        if (controller.signal.aborted) return;
        const asignadas = data.materias || [];
        setMaterias(asignadas);
        setEstadoMaterias('listo');
      })
      .catch(() => {
        if (!controller.signal.aborted) setEstadoMaterias('error');
      });
    return () => controller.abort();
  }, [esDocente, usuario?.id]);

  useEffect(() => {
    const controller = new AbortController();
    const fetchStats = async () => {
      if (esDocente && !idMateria) {
        setLoading(false);
        return;
      }
      setLoading(true);
      setErrorResumen(false);
      try {
        let peticiones = [];

        if (rol === ROLES.ADMINISTRADOR) {
          peticiones = [
            ['usuarios', api.get('/usuarios')],
            ['estudiantes', api.get('/estudiantes')],
            ['ambientes', api.get('/ambientes')],
          ];
        }

        if (rol === ROLES.DOCENTE) {
          const config = { params: { id_asignatura: idMateria, per_page: 1 }, signal: controller.signal };
          peticiones = [
            ['examenes', api.get('/examenes', config)],
            ['estudiantes', api.get('/estudiantes', config)],
          ];
        }

        if (rol === ROLES.CONTROL_INGRESO) {
          peticiones = [
            ['ingresos', api.get('/ingresos')],
            ['incidencias', api.get('/incidencias')],
          ];
        }

        const resultados = await Promise.allSettled(
          peticiones.map(([, peticion]) => peticion)
        );
        if (controller.signal.aborted) return;

        const nuevosStats = {
          usuarios: 0,
          examenes: 0,
          estudiantes: 0,
          ambientes: 0,
          ingresos: 0,
          incidencias: 0,
        };

        resultados.forEach((resultado, index) => {
          const [nombre] = peticiones[index];
          if (resultado.status === 'fulfilled') {
            nuevosStats[nombre] = obtenerTotal(resultado.value);
          } else if (esDocente) {
            nuevosStats[nombre] = '—';
            setErrorResumen(true);
          }
        });

        setStats(nuevosStats);
        setMateriaConsultada(idMateria);
      } catch (error) {
        console.error('Error al cargar el panel:', error);
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    };

    fetchStats();
    return () => controller.abort();
  }, [rol, esDocente, idMateria]);

  const configuracion = {
    [ROLES.ADMINISTRADOR]: {
      titulo: 'Panel de administración',
      descripcion: 'Resumen de usuarios, estudiantes y ambientes del sistema.',
      tarjetas: [
        {
          titulo: 'Usuarios',
          valor: stats.usuarios,
          icono: 'bi-person-gear',
          color: 'primary',
        },
        {
          titulo: 'Estudiantes',
          valor: stats.estudiantes,
          icono: 'bi-people',
          color: 'success',
        },
        {
          titulo: 'Ambientes',
          valor: stats.ambientes,
          icono: 'bi-building',
          color: 'warning',
        },
      ],
      accesos: [
        {
          to: '/usuarios',
          label: 'Gestionar usuarios',
          icono: 'bi-person-gear',
        },
        {
          to: '/ambientes',
          label: 'Gestionar ambientes',
          icono: 'bi-building',
        },
        {
          to: '/estudiantes',
          label: 'Gestionar estudiantes',
          icono: 'bi-people',
        },
      ],
    },

    [ROLES.DOCENTE]: {
      titulo: 'Panel docente',
      descripcion: `Bienvenido${usuario?.nombre ? `, ${usuario.nombre}` : ''}. Accede a la gestión académica de tus exámenes.`,
      tarjetas: [
        {
          titulo: 'Mis exámenes',
          valor: stats.examenes,
          to: '/examenes',
          icono: 'bi-journal-check',
          color: 'primary',
        },
        {
          titulo: 'Estudiantes',
          valor: stats.estudiantes,
          to: '/estudiantes',
          icono: 'bi-people',
          color: 'success',
        },
      ],
      accesos: [
        {
          to: '/examenes',
          label: 'Mis exámenes',
          icono: 'bi-journal-check',
        },
        {
          to: '/estudiantes',
          label: 'Estudiantes',
          icono: 'bi-people',
        },
        {
          to: '/habilitaciones',
          label: 'Habilitaciones',
          icono: 'bi-person-check',
        },
        {
          to: '/reportes',
          label: 'Reportes',
          icono: 'bi-bar-chart',
        },
      ],
    },

    [ROLES.CONTROL_INGRESO]: {
      titulo: 'Panel de control de ingreso',
      descripcion: `Bienvenido${usuario?.nombre ? `, ${usuario.nombre}` : ''}. Gestiona el ingreso y las incidencias de los estudiantes.`,
      tarjetas: [
        {
          titulo: 'Ingresos',
          valor: stats.ingresos,
          icono: 'bi-box-arrow-in-right',
          color: 'success',
        },
        {
          titulo: 'Incidencias',
          valor: stats.incidencias,
          icono: 'bi-exclamation-triangle',
          color: 'danger',
        },
      ],
      accesos: [
        {
          to: '/control-ingreso',
          label: 'Control de ingreso',
          icono: 'bi-box-arrow-in-right',
        },
        {
          to: '/incidencias',
          label: 'Registrar incidencia',
          icono: 'bi-exclamation-triangle',
        },
        {
          to: '/reportes',
          label: 'Consultar reportes',
          icono: 'bi-bar-chart',
        },
      ],
    },
  };

  const panel = configuracion[rol];

  if (!panel) {
    return (
      <div className="alert alert-warning">
        No se pudo determinar el rol del usuario.
      </div>
    );
  }

  return (
    <div>
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
          <h2 className="fw-bold mb-1">{panel.titulo}</h2>
          <p className="text-muted mb-0">{panel.descripcion}</p>
        </div>

        <div className="border rounded-3 bg-white px-3 py-2 small shadow-sm">
          <i className="bi bi-shield-check me-2 text-primary"></i>
          <span className="text-muted">Rol: </span>
          <span className="fw-semibold">{rol}</span>
        </div>
      </div>

      {esDocente && (
        <div className="mb-4">
          <label htmlFor="panel-materia" className="form-label fw-semibold text-primary">
            <i className="bi bi-journal-bookmark me-2" aria-hidden="true" />Materia asignada
          </label>
          <select id="panel-materia" className="form-select w-auto mw-100" value={idMateria}
            onChange={(evento) => setIdMateria(evento.target.value)} disabled={!materias.length}>
            {!materias.length && <option value="">{estadoMaterias === 'cargando' ? 'Cargando materias…' : 'Sin materias disponibles'}</option>}
            {materias.map((materia) => (
              <option key={materia.id_asignatura} value={materia.id_asignatura}>
                {materia.nombre || materia.asignatura}
              </option>
            ))}
          </select>
          {estadoMaterias === 'listo' && !materias.length && (
            <div className="alert alert-info mt-3 mb-0" role="status">No tienes materias asignadas actualmente</div>
          )}
          {estadoMaterias === 'error' && (
            <div className="alert alert-danger mt-3 mb-0" role="alert">No se pudieron cargar tus materias asignadas.</div>
          )}
        </div>
      )}
      {esDocente && materiaConsultada === idMateria && errorResumen && (
        <div className="alert alert-warning" role="alert">No se pudieron cargar todos los totales de la materia.</div>
      )}

      <div className="row g-3 mb-4">
        {panel.tarjetas.map((tarjeta) => (
          <div
            className="col-12 col-sm-6 col-lg-4 col-xl"
            key={tarjeta.titulo}
          >
            <div className="card h-100 border-0 shadow-sm rounded-3">
              <div className="card-body p-3">
                <div className="d-flex justify-content-between align-items-start mb-3">
                  <span className="text-muted small fw-semibold">
                    {esDocente && materiaActiva
                      ? <Link className="stretched-link text-decoration-none" to={conMateria(tarjeta.to)}>{tarjeta.titulo}</Link>
                      : tarjeta.titulo}
                  </span>

                  <div
                    className={`bg-${tarjeta.color}-subtle text-${tarjeta.color} rounded-3 d-flex align-items-center justify-content-center`}
                    style={{
                      width: '38px',
                      height: '38px',
                    }}
                  >
                    <i className={`bi ${tarjeta.icono}`}></i>
                  </div>
                </div>

                <h3 className="fw-bold mb-1">
                  {esDocente
                    ? (estadoMaterias === 'cargando' || (idMateria && (loading || materiaConsultada !== idMateria))
                      ? <span className="spinner-border spinner-border-sm" role="status" aria-label="Cargando total" />
                      : idMateria ? tarjeta.valor : 0)
                    : loading ? '...' : tarjeta.valor}
                </h3>

                <span className="text-muted small">
                  {esDocente ? nombreMateria : 'Registros disponibles'}
                </span>
              </div>
            </div>
          </div>
        ))}
      </div>

      <div className="card border-0 shadow-sm rounded-3">
        <div className="card-header bg-white border-0 pt-4 px-4">
          <h5 className="fw-bold mb-1">Accesos rápidos</h5>
          <p className="text-muted small mb-0">
            Opciones disponibles para tu rol
          </p>
        </div>

        <div className="card-body p-4">
          <div className="row g-3">
            {panel.accesos.map((acceso) => (
              <div
                className="col-12 col-md-6 col-xl-3"
                key={acceso.to}
              >
                {esDocente && !materiaActiva ? (
                  <button type="button" disabled className="btn btn-outline-primary w-100 h-100 py-3">{acceso.label}</button>
                ) : <Link
                  to={esDocente ? conMateria(acceso.to) : acceso.to}
                  className="btn btn-outline-primary w-100 h-100 py-3 d-flex align-items-center justify-content-center"
                >
                  <i className={`bi ${acceso.icono} me-2`}></i>
                  {acceso.label}
                </Link>}
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
