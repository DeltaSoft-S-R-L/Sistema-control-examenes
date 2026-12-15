import React, { useState, useEffect, useRef } from "react";
import { Link, useLocation } from "react-router-dom";
import api from "../services/api";
import StudentCard from "../components/estudiantes/StudentCard";
import FormularioDecision from "../components/FormularioDecision";
import MotivoInhabilitacionModal from "../components/habilitaciones/MotivoInhabilitacionModal";
import QrScanner from "../components/qr/QrScanner";
import ModalAmbienteIncorrecto from "../components/habilitaciones/ModalAmbienteIncorrecto";
import IngresosSesion from "../components/incidencias/IngresosSesion";
import { getUsuario, ROLES } from "../utils/auth";
import { eliminarDecisionesOffline, guardarCacheOffline, leerCacheOffline, guardarIngresoOffline, listarIngresosOffline } from "../services/offlineHabilitaciones";

export function RutaControlIngreso({ metodoInicial }) {
  const { pathname, search } = useLocation();

  return <ControlIngreso key={search} busqueda={search} ruta={pathname} metodoInicial={metodoInicial} />;
}

export default function ControlIngreso({ busqueda = "", ruta = "/control-ingreso", metodoInicial = "qr" }) {
  const parametros = new URLSearchParams(busqueda);
  const examenSolicitado = parametros.get("examen") ?? parametros.get("id_examen");
  const ambienteSolicitado = parametros.get("ambiente") ?? parametros.get("id_asignacion_ambiente");
  const [examenes, setExamenes] = useState([]);
  const [ambitoDenegado, setAmbitoDenegado] = useState(false);
  const [examenSeleccionado, setExamenSeleccionado] = useState("");
  const [estudiantesAsignados, setEstudiantesAsignados] = useState([]);
  const [cargandoEstudiantesAsignados, setCargandoEstudiantesAsignados] = useState(false);
  const [errorEstudiantesAsignados, setErrorEstudiantesAsignados] = useState(null);
  const [metodo, setMetodo] = useState(metodoInicial);
  const [tipoDocumento, setTipoDocumento] = useState("CI");

  // Entradas
  const [identificador, setIdentificador] = useState("");
  const [tokenQr, setTokenQr] = useState("");

  // Estados de verificación
  const [loading, setLoading] = useState(false);
  const [errorAlerta, setErrorAlerta] = useState(null);
  const [resultado, setResultado] = useState(null);
  const [mostrarModalMotivo, setMostrarModalMotivo] = useState(false);
  const [confirmarSuplantacion, setConfirmarSuplantacion] = useState(false);
  const [avisoSuplantacion, setAvisoSuplantacion] = useState(false);
  const [confirmandoIngreso, setConfirmandoIngreso] = useState(false);
  const [ingresoConfirmado, setIngresoConfirmado] = useState(false);

  // HU-180: Estados del Modal Ámbar
  const [mostrarModalAmbiente, setMostrarModalAmbiente] = useState(false);
  const [ambienteAsignado, setAmbienteAsignado] = useState(null);

  // HU-166: Operador logueado
  const [operador, setOperador] = useState(null);

  // Estados de registro de ingreso y doble ingreso
  const [asignacionSeleccionada, setAsignacionSeleccionada] = useState("");
  const [registrando, setRegistrando] = useState(false);
  const [ingresoRegistrado, setIngresoRegistrado] = useState(false);
  const [dobleIngreso, setDobleIngreso] = useState(null);
  const [ingresosSesion, setIngresosSesion] = useState([]);
  const [habilitacionesOffline, setHabilitacionesOffline] = useState([]);
  const [ingresosPendientes, setIngresosPendientes] = useState(0);
  const [verificacionLocal, setVerificacionLocal] = useState(false);

  // Cámara para QR en celular
  const [camaraActiva, setCamaraActiva] = useState(false);
  const [errorCamara, setErrorCamara] = useState(null);

  const inputIdentificadorRef = useRef(null);
  const examenActivo = examenes.find(
    (examen) => Number(examen.id_examen) === Number(examenSeleccionado),
  );

  // Optimización HU-160: Referencias para audio y timeout
  const audioErrorRef = useRef(new Audio("/error.mp3"));
  const timeoutRef = useRef(null);

  // Examen y ambientes seleccionados
  const examenActual = examenes.find(
    (ex) => String(ex.id_examen) === String(examenSeleccionado),
  );

  const asignaciones = examenActual?.asignaciones_ambiente || [];
  const esControlIngreso = operador?.rol === ROLES.CONTROL_INGRESO;
  const puedeOperar = Boolean(examenActual) &&
    (operador?.rol !== ROLES.CONTROL_INGRESO || asignaciones.some(
      (asignacion) => String(asignacion.id_asignacion_ambiente) === asignacionSeleccionada,
    ));

  const cargarIngresosSesion = async () => {
    if (!examenSeleccionado) { setIngresosSesion([]); return; }
    try {
      const response = await api.get(`/ingresos?id_examen=${examenSeleccionado}`);
      const data = response.data?.data || response.data || [];
      setIngresosSesion(Array.isArray(data) ? data : []);
      await guardarCacheOffline(`${getUsuario()?.id_usuario}:ingresos:${examenSeleccionado}`, Array.isArray(data) ? data : []);
    } catch (error) {
      console.error("No se pudieron cargar los ingresos del examen:", error);
      const cache = await leerCacheOffline(`${getUsuario()?.id_usuario}:ingresos:${examenSeleccionado}`);
      setIngresosSesion(Array.isArray(cache) ? cache : []);
    }
  };

  useEffect(() => { cargarIngresosSesion(); }, [examenSeleccionado]);

  useEffect(() => {
    if (!examenSeleccionado) { setHabilitacionesOffline([]); return; }
    let activa = true;
    const clave = `${getUsuario()?.id_usuario}:habilitaciones:${JSON.stringify(Number(examenSeleccionado))}`;
    api.get('/habilitaciones', { params: { id_examen: examenSeleccionado, per_page: 1000 } })
      .then(async ({ data }) => {
        const filas = data.data || data || [];
        if (!activa) return;
        setHabilitacionesOffline(filas);
        await guardarCacheOffline(clave, filas);
      })
      .catch(async () => {
        const cache = await leerCacheOffline(clave);
        if (activa && cache) setHabilitacionesOffline(cache);
      });
    return () => { activa = false; };
  }, [examenSeleccionado]);

  const sincronizarIngresosOffline = async () => {
    const pendientes = await listarIngresosOffline(getUsuario()?.id_usuario);
    setIngresosPendientes(pendientes.length);
    for (const ingreso of pendientes) {
      try {
        const { data } = await api.post('/ingresos/confirmar', {
          id_examen: ingreso.id_examen,
          id_habilitacion: ingreso.id_habilitacion,
          id_asignacion_ambiente: ingreso.id_asignacion_ambiente,
        });
        await eliminarDecisionesOffline([ingreso.client_id]);
        const guardado = data.data || data;
        setIngresosSesion((actuales) => actuales.map((fila) => fila.id_offline === ingreso.client_id
          ? { ...fila, ...guardado, estado: 'EN_SALA', id_offline: undefined }
          : fila));
      } catch (error) {
        if (!navigator.onLine) break;
        console.error('No se pudo sincronizar un ingreso offline:', error);
      }
    }
    setIngresosPendientes((await listarIngresosOffline(getUsuario()?.id_usuario)).length);
  };

  useEffect(() => {
    const online = () => sincronizarIngresosOffline().catch((error) => console.error(error));
    window.addEventListener('online', online);
    sincronizarIngresosOffline().catch((error) => console.error(error));
    return () => window.removeEventListener('online', online);
  }, []);

  // Cargar exámenes
  useEffect(() => {
    setOperador(getUsuario());
    cargarExamenes();

    return () => {
      detenerCamara();
      if (timeoutRef.current) {
        clearTimeout(timeoutRef.current);
      }
    };
  }, []);

  const cargarExamenes = async () => {
    try {
      const filtros = { per_page: 100 };
      const materia = parametros.get("id_asignatura");
      if (materia && getUsuario()?.rol === ROLES.DOCENTE) filtros.id_asignatura = materia;
      const res = await api.get("/examenes", { params: filtros });
      const lista = [...(res.data.data || res.data || [])];
      for (let page = 2; page <= (res.data.last_page ?? 1); page++) {
        const respuesta = await api.get("/examenes", { params: { ...filtros, page } });
        lista.push(...respuesta.data.data);
      }

      const examenInicial = lista.find((examen) =>
        (examenSolicitado === null || String(examen.id_examen) === examenSolicitado) &&
        (ambienteSolicitado === null || examen.asignaciones_ambiente?.some(
          (asignacion) => String(asignacion.id_asignacion_ambiente) === ambienteSolicitado,
        )),
      );

      setExamenes(lista);
      await guardarCacheOffline(`${getUsuario()?.id_usuario}:examenes-control`, lista);

      if (examenInicial) {
        setExamenSeleccionado(String(examenInicial.id_examen));
      } else if (examenSolicitado !== null || ambienteSolicitado !== null) {
        setAmbitoDenegado(true);
      }
    } catch (err) {
      console.error("Error al cargar exámenes:", err);
      const cache = await leerCacheOffline(`${getUsuario()?.id_usuario}:examenes-control`);
      if (cache) {
        const examenInicial = cache.find((examen) => String(examen.id_examen) === String(examenSolicitado || cache[0]?.id_examen));
        setExamenes(cache);
        if (examenInicial) setExamenSeleccionado(String(examenInicial.id_examen));
      } else setErrorAlerta("No hay exámenes guardados en este dispositivo. Conéctese antes de iniciar el control offline.");
    }
  };

  useEffect(() => {
    const examen = examenes.find(
      (ex) => String(ex.id_examen) === String(examenSeleccionado),
    );

    const asignacionesExamen = examen?.asignaciones_ambiente || [];

    const ambienteInicial = asignacionesExamen.find(
      (asignacion) => String(asignacion.id_asignacion_ambiente) === ambienteSolicitado,
    ) ?? asignacionesExamen[0];
    setAsignacionSeleccionada(
      ambienteInicial ? String(ambienteInicial.id_asignacion_ambiente) : "",
    );
  }, [examenSeleccionado, examenes, ambienteSolicitado]);

  useEffect(() => {
    if (!esControlIngreso || !examenSeleccionado || !asignacionSeleccionada) {
      setEstudiantesAsignados([]);
      setCargandoEstudiantesAsignados(false);
      setErrorEstudiantesAsignados(null);
      return undefined;
    }

    let solicitudActiva = true;
    setEstudiantesAsignados([]);
    setCargandoEstudiantesAsignados(true);
    setErrorEstudiantesAsignados(null);

    api.get(`/examenes/${examenSeleccionado}`)
      .then(({ data }) => {
        if (!solicitudActiva) return;
        const habilitaciones = Array.isArray(data?.habilitaciones) ? data.habilitaciones : [];
        const idAmbienteSeleccionado = Number(asignacionSeleccionada);

        setEstudiantesAsignados(habilitaciones.filter((habilitacion) => (
          habilitacion.id_asignacion_ambiente == null
          || Number(habilitacion.id_asignacion_ambiente) === idAmbienteSeleccionado
        )));
      })
      .catch((error) => {
        if (!solicitudActiva) return;
        console.error("No se pudieron cargar los estudiantes asignados:", error);
        setErrorEstudiantesAsignados("No se pudo cargar la lista de estudiantes asignados.");
      })
      .finally(() => {
        if (solicitudActiva) setCargandoEstudiantesAsignados(false);
      });

    return () => {
      solicitudActiva = false;
    };
  }, [esControlIngreso, examenSeleccionado, asignacionSeleccionada]);

  // Activar y detener el lector QR integrado.
  // QrScanner administra internamente el acceso y liberación de la cámara.
  const iniciarCamara = () => {
    if (!puedeOperar) return;
    setErrorCamara(null);
    setCamaraActiva(true);
  };

  const detenerCamara = () => {
    setCamaraActiva(false);
  };

  // HU-160: Función reutilizable para el Feedback Sensorial
  const dispararAlertaRechazo = () => {
    if (navigator.vibrate) navigator.vibrate([200, 100, 200]);

    if (audioErrorRef.current) {
      audioErrorRef.current.currentTime = 0;
      audioErrorRef.current
        .play()
        .catch((e) => console.warn("Reproducción bloqueada", e));
    }

    if (timeoutRef.current) clearTimeout(timeoutRef.current);

    timeoutRef.current = setTimeout(() => {
      setLoading(false);
    }, 2000);
  };

  const procesarErrorVerificacion = (err) => {
    const responseData = err.response?.data;
    const codigo = responseData?.code || responseData?.error;
    console.error("Error en verificación:", err.response?.status, codigo);

    if (responseData?.motivo_rechazo === "EXAMEN_SIN_HABILITADOS" && !responseData.confirmacion_suplantacion) {
      setResultado(null);
      setErrorAlerta(responseData.message || "Este examen aún no cuenta con estudiantes habilitados.");
      dispararAlertaRechazo();
      return;
    }

    // Mostrar la discrepancia en la tarjeta ámbar.
    if (
      codigo === "AULA_INCORRECTA" || codigo === "AMBIENTE_INCORRECTO"
    ) {
      const aula =
        responseData.ambiente_asignado ||
        responseData.aula_asignada ||
        {};

      setResultado((actual) => ({
        ...actual,
        estudiante: responseData.estudiante || actual?.estudiante || null,
        confirmacionSuplantacion: responseData.confirmacion_suplantacion,
        habilitacion: {
          ...actual?.habilitacion,
          estado: "AULA_INCORRECTA",
          ambiente_asignado: aula,
        },
      }));

      setMostrarModalAmbiente(false);
      if (navigator.vibrate) navigator.vibrate([100, 50, 100]);
      setLoading(false);
      return;
    }

    // Mostrar el rechazo aunque la API no envíe una ficha del estudiante.
    if (["NO_ASOCIADO", "EXAMEN_NO_CORRESPONDIENTE"].includes(codigo)) {
      const documentoConsultado = metodo === "ci_sis" ? identificador : "QR Ajeno";
      const estudianteFallback = {
        nombre: "Estudiante No Asociado",
        apellido: "",
        documento: documentoConsultado,
        identificador: documentoConsultado,
      };
      const mensaje = responseData.message || "El estudiante no pertenece a este examen.";

      setResultado({
        metodo,
        estudiante: responseData.estudiante ?? estudianteFallback,
        confirmacionSuplantacion: responseData.confirmacion_suplantacion,
        habilitacion: {
          estado: "NO_ASOCIADO",
          mensaje,
          motivo: mensaje,
        },
      });
      dispararAlertaRechazo();
      return;
    }

    if (["NO_HABILITADO", "REINGRESO_NO_PERMITIDO"].includes(codigo) && responseData.estudiante) {
      const estado = responseData.estado_habilitacion === "EXPULSADO"
        ? "EXPULSADO"
        : codigo === "REINGRESO_NO_PERMITIDO" ? "REINGRESO" : "NO_HABILITADO";

      setResultado({
        metodo,
        estudiante: responseData.estudiante,
        habilitacion: {
          estado,
          mensaje: responseData.message,
          motivo: responseData.motivo || responseData.message,
          ingreso_previo: responseData.ingreso_previo,
        },
      });
      dispararAlertaRechazo();
      return;
    }

    const msg = err.response?.status >= 500
      ? "El servidor no pudo completar la verificación. Intente nuevamente."
      : responseData?.message || (err.response
        ? "No se pudo verificar al estudiante. Intente nuevamente."
        : "No se pudo conectar con el servidor de verificación. Intente nuevamente.");

    setErrorAlerta(msg);
    dispararAlertaRechazo();
  };

  const verificarDocumentoEnCache = async () => {
    const valor = identificador.trim().replace(/\s+/g, '').toUpperCase();
    const registro = habilitacionesOffline.find((item) => {
      const estudiante = item.estudiante || {};
      const documento = tipoDocumento === 'CI' ? estudiante.ci : estudiante.codigo_universitario;
      return String(documento || '').replace(/\s+/g, '').toUpperCase() === valor;
    });
    if (!registro) {
      setErrorAlerta('No se encontró al estudiante en los datos guardados para este examen. Conecte el dispositivo para verificarlo.');
      setLoading(false);
      return;
    }
    const estudiante = registro.estudiante || {};
    const habilitacion = registro;
    const tieneIngreso = registro.tiene_ingreso || ingresosSesion.some((item) => Number(item.id_habilitacion) === Number(registro.id_habilitacion));
    const asignacionValida = operador?.rol === ROLES.DOCENTE
      || String(registro.id_asignacion_ambiente) === String(asignacionSeleccionada);
    if (String(registro.estado).toUpperCase() !== 'HABILITADO' || tieneIngreso || !asignacionValida) {
      setResultado({
        metodo: 'ci_sis',
        estudiante: { id_estudiante: estudiante.id_estudiante, nombre: estudiante.nombre, apellido: estudiante.apellido, ci: estudiante.ci, codigo_universitario: estudiante.codigo_universitario },
        examen: examenActivo,
        habilitacion: { ...habilitacion, estado: tieneIngreso ? 'REINGRESO' : asignacionValida ? registro.estado : 'AULA_INCORRECTA', habilitado: false, motivo: tieneIngreso ? 'Ya existe un ingreso registrado.' : 'El estado o ambiente no permite el ingreso sin conexión.' },
      });
      setLoading(false);
      return;
    }
    const resultadoLocal = await guardarResultadoVerificacion({
      metodo: 'CI/SIS',
      estudiante: { id: estudiante.id_estudiante, nombres: estudiante.nombre, apellidos: estudiante.apellido, ci: estudiante.ci, codigo_sis: estudiante.codigo_universitario, foto_url: estudiante.foto?.url },
      examen: { id: examenActivo.id_examen, asignatura: examenActivo.asignatura?.nombre, fecha: examenActivo.fecha, hora: examenActivo.hora_inicio },
      habilitacion: { ...habilitacion, habilitado: true, estado: 'HABILITADO' },
    });
    setLoading(false);
    setVerificacionLocal(true);
    return resultadoLocal;
  };

  // Verificar estudiante por CI/SIS
  const handleVerificarDocumento = async (e) => {
    if (e) e.preventDefault();

    if (!identificador.trim()) {
      setErrorAlerta("Por favor ingrese el número de CI o Código SIS.");
      return;
    }

    if (!puedeOperar) {
      setErrorAlerta("Seleccione una sesión de examen activa.");
      return;
    }

    setLoading(true);
    setVerificacionLocal(false);
    setErrorAlerta(null);
    setAvisoSuplantacion(false);
    setResultado(null);
    setDobleIngreso(null);
    setIngresoRegistrado(false);

    try {
      const res = await api.post("/verificaciones/documento", {
        tipo: tipoDocumento,
        valor: identificador.trim(),
        examen_id: examenSeleccionado,
        id_asignacion_ambiente: asignacionSeleccionada,
      });

      const resultadoVerificado = await guardarResultadoVerificacion(res.data);

      const estado =
        res.data?.habilitacion?.estado ||
        res.data?.estado_verificacion ||
        res.data?.estado;

      if (String(estado).toUpperCase() !== "HABILITADO") {
        dispararAlertaRechazo();
      } else if (res.data?.habilitacion?.autorizacion_excepcional) {
        setLoading(false);
        await handleConfirmarIngreso(resultadoVerificado);
      } else {
        setLoading(false);
      }
    } catch (err) {
      if (!navigator.onLine) await verificarDocumentoEnCache();
      else procesarErrorVerificacion(err);
    }
  };

  // Verificar estudiante por QR
  const handleVerificarQr = async (tokenParaEnviar) => {
    const token = tokenParaEnviar || tokenQr;

    if (!token.trim()) {
      setErrorAlerta("Ingrese o escanee un código QR válido.");
      return;
    }

    if (!puedeOperar) {
      setErrorAlerta("Seleccione una sesión de examen activa.");
      return;
    }

    setLoading(true);
    setErrorAlerta(null);
    setAvisoSuplantacion(false);
    setResultado(null);
    setDobleIngreso(null);
    setIngresoRegistrado(false);

    try {
      const res = await api.post("/verificaciones/qr", {
        token: token.trim(),
        examen_id: examenSeleccionado,
        id_asignacion_ambiente: asignacionSeleccionada,
      });

      const resultadoVerificado = await guardarResultadoVerificacion(res.data);
      detenerCamara();

      const estado =
        res.data?.habilitacion?.estado ||
        res.data?.estado_verificacion ||
        res.data?.estado;

      if (String(estado).toUpperCase() !== "HABILITADO") {
        dispararAlertaRechazo();
      } else if (res.data?.habilitacion?.autorizacion_excepcional) {
        setLoading(false);
        await handleConfirmarIngreso(resultadoVerificado);
      } else {
        setLoading(false);
      }
    } catch (err) {
      procesarErrorVerificacion(err);
    }
  };

  // Continuar con el siguiente estudiante
  const handleSiguienteEstudiante = () => {
    setResultado(null);
    setErrorAlerta(null);
    setIdentificador("");
    setTokenQr("");
    setMostrarModalMotivo(false);
    setConfirmarSuplantacion(false);
    setIngresoConfirmado(false);
    setDobleIngreso(null);
    setIngresoRegistrado(false);

    // HU-180: Limpiar estados del modal ámbar
    setMostrarModalAmbiente(false);
    setAmbienteAsignado(null);

    if (metodo === "ci_sis") {
      setTimeout(() => {
        inputIdentificadorRef.current?.focus();
      }, 100);
    }
  };

  // Continuar después de detectar doble ingreso
  const handleContinuarEscaneando = () => {
    setDobleIngreso(null);
    setIngresoRegistrado(false);
    setResultado(null);
    setErrorAlerta(null);
    setIdentificador("");
    setTokenQr("");

    if (metodo === "qr") {
      setTimeout(() => {
        iniciarCamara();
      }, 200);
    } else {
      setTimeout(() => {
        inputIdentificadorRef.current?.focus();
      }, 100);
    }
  };

  const handleConfirmarIngreso = async (verificacion = resultado) => {
    if (!puedeOperar || confirmandoIngreso || ingresoConfirmado) return;

    const idExamen = verificacion?.examen?.id_examen || examenSeleccionado;

    const idHabilitacion = verificacion?.habilitacion?.id_habilitacion;

    const idAsignacionAmbiente =
      asignacionSeleccionada || verificacion?.habilitacion?.id_asignacion_ambiente;

    if (!idExamen || !idHabilitacion || !idAsignacionAmbiente) {
      setErrorAlerta(
        "No se encontraron los datos necesarios para registrar el ingreso.",
      );
      return;
    }

    setConfirmandoIngreso(true);
    setErrorAlerta(null);

    try {
      if (!navigator.onLine) {
        const pendiente = await guardarIngresoOffline({
          id_usuario: operador?.id_usuario,
          id_examen: Number(idExamen),
          id_habilitacion: Number(idHabilitacion),
          id_asignacion_ambiente: Number(idAsignacionAmbiente),
          creada_en: new Date().toISOString(),
        });
        const filaLocal = {
          id_ingreso: `OFF-${pendiente.client_id}`,
          id_offline: pendiente.client_id,
          id_habilitacion: Number(idHabilitacion),
          id_examen: Number(idExamen),
          id_asignacion_ambiente: Number(idAsignacionAmbiente),
          fecha_hora: pendiente.creada_en,
          estado: 'PENDIENTE_SYNC',
          habilitacion: { estudiante: verificacion.estudiante },
          asignacion_ambiente: { ambiente: asignaciones.find((item) => String(item.id_asignacion_ambiente) === String(idAsignacionAmbiente))?.ambiente },
          usuario: operador,
        };
        setIngresosSesion((actuales) => [filaLocal, ...actuales]);
        setResultado((actual) => ({ ...actual, ingreso: filaLocal, fecha_hora: filaLocal.fecha_hora }));
        setIngresoConfirmado(true);
        setIngresoRegistrado(true);
        setIngresosPendientes((actual) => actual + 1);
        setErrorAlerta(null);
        return;
      }
      // El backend obtiene el controlador desde la sesión autenticada.
      const resp = await api.post("/ingresos/confirmar", {
        id_examen: idExamen,
        id_habilitacion: idHabilitacion,
        id_asignacion_ambiente: idAsignacionAmbiente,
      });

      const datosIngreso = resp.data?.data || resp.data || {};
      setResultado((actual) => ({
        ...actual,
        ingreso: datosIngreso,
        fecha_hora: datosIngreso.fecha_hora || actual?.fecha_hora,
      }));

      setIngresoConfirmado(true);
      setIngresoRegistrado(true);
      await cargarIngresosSesion();
    } catch (err) {
      const data = err.response?.data || {};
      const codigo = data.code || data.error;
      if (
        codigo === "AULA_INCORRECTA" ||
        codigo === "AMBIENTE_INCORRECTO"
      ) {
        const aula =
          data.ambiente_asignado ||
          data.aula_asignada ||
          {};

        setResultado((actual) => ({
          ...actual,
          estudiante: data.estudiante || actual?.estudiante,
          confirmacionSuplantacion: data.confirmacion_suplantacion,
          habilitacion: {
            ...actual?.habilitacion,
            estado: "AULA_INCORRECTA",
            ambiente_asignado: aula,
          },
        }));

        setMostrarModalAmbiente(false);
        return;
      }

      if (
        codigo === "REINGRESO_NO_PERMITIDO" ||
        (!codigo && err.response?.status === 409)
      ) {
        setDobleIngreso({
          mensaje:
            data.message || "El estudiante ya tiene un ingreso registrado.",
          fechaHora:
            data.fecha_hora_primer_ingreso || data.primer_ingreso || null,
        });
        return;
      }

      if (["NO_ASOCIADO", "NO_HABILITADO"].includes(codigo)) {
        setResultado(null);
        procesarErrorVerificacion(err);
        return;
      }

      if (["FOTO_OBLIGATORIA", "CONTROL_NO_ASIGNADO", "AMBIENTE_NO_CORRESPONDE"].includes(codigo)) {
        setResultado(null);
      }

      const msg = err.response?.status >= 500
        ? "El servidor no pudo registrar el ingreso. Intente nuevamente."
        : data.message || "No se pudo registrar el ingreso. Intente nuevamente.";

      setErrorAlerta(msg);
    } finally {
      setConfirmandoIngreso(false);
    }
  };
  const guardarResultadoVerificacion = async (verificacion) => {
    const estudianteVerificado = verificacion.estudiante;
    const examenVerificado = verificacion.examen;

    const idEstudiante = estudianteVerificado?.id;
    const idExamen = examenVerificado?.id || Number(examenSeleccionado);

    if (!idEstudiante || !idExamen) {
      throw new Error(
        "La respuesta de verificación no contiene los datos del estudiante y del examen.",
      );
    }

    const habilitacion = verificacion.habilitacion;

    if (!habilitacion || typeof habilitacion.habilitado !== "boolean") {
      throw new Error(
        "La respuesta de verificación no contiene un estado de habilitación válido.",
      );
    }

    const resultadoNormalizado = {
      metodo: verificacion.metodo,
      estudiante: {
        id_estudiante: idEstudiante,
        nombre: estudianteVerificado.nombres,
        apellido: estudianteVerificado.apellidos,
        ci: estudianteVerificado.ci,
        codigo_universitario: estudianteVerificado.codigo_sis,
        foto_url:
          estudianteVerificado.foto_url ||
          estudianteVerificado.url_foto ||
          null,
        url_foto:
          estudianteVerificado.url_foto ||
          estudianteVerificado.foto_url ||
          null,
      },
      examen: {
        id_examen: idExamen,
        nombre: examenActivo?.nombre,
        asignatura: examenVerificado.asignatura,
        fecha: examenVerificado.fecha,
        hora_inicio: examenVerificado.hora,
      },
      habilitacion,
      antecedentesDisciplinarios: verificacion.antecedentes_disciplinarios ?? [],
    };

    setResultado(resultadoNormalizado);
    return resultadoNormalizado;
  };
  if (ambitoDenegado) {
    return (
      <div className="alert alert-danger m-3" role="alert">
        No tienes asignado el examen o el ambiente solicitado.{" "}
        <Link to={ruta}>Ver mis asignaciones</Link>
      </div>
    );
  }

  return (
    <div
      className="container-fluid px-2 py-3 px-md-4"
      style={{ maxWidth: "650px", margin: "0 auto" }}
    >
      <div className="text-center mb-3">
        <h3 className="fw-bold text-primary mb-1">
          <i className="bi bi-shield-check me-2"></i>
          Control de Ingreso
        </h3>

        <p className="text-muted small mb-0">
          Verificación de credenciales en tiempo real
        </p>

        {operador && (
          <div className="mt-2 d-inline-block bg-primary bg-opacity-10 text-primary border border-primary-subtle rounded-pill px-3 py-1 fw-semibold small">
            <i className="bi bi-person-badge me-2"></i>
            Controlador: {operador.nombres || operador.nombre}{" "}
            {operador.apellidos || operador.apellido}
          </div>
        )}
      </div>

      <div className="card border-0 shadow-sm rounded-4 mb-3">
        <div className="card-body p-3">
          <label htmlFor="control-examen" className="form-label small fw-bold text-uppercase text-muted mb-1">
            <i className="bi bi-journal-text me-1 text-primary"></i>
            Sesión de Examen Activa
          </label>

          <select
            id="control-examen"
            className="form-select fw-semibold"
            value={examenSeleccionado}
            onChange={(e) => {
              setExamenSeleccionado(e.target.value);
              setResultado(null);
              setIngresoConfirmado(false);
              setDobleIngreso(null);
              setIngresoRegistrado(false);
              setErrorAlerta(null);
            }}
            disabled={loading || registrando}
          >
            {examenes.length === 0 ? (
              <option value="">No hay exámenes disponibles</option>
            ) : (
              examenes.map((ex) => (
                <option key={ex.id_examen} value={ex.id_examen}>
                  {ex.nombre} (
                  {ex.fecha ? String(ex.fecha).substring(0, 10) : ""} -{" "}
                  {ex.hora_inicio})
                </option>
              ))
            )}
          </select>

          <div className="mt-3">
            <label htmlFor="control-ambiente" className="form-label small fw-bold text-uppercase text-muted">
              Ambiente asignado
            </label>

            <select
              id="control-ambiente"
              className="form-select"
              value={asignacionSeleccionada}
              onChange={(e) => setAsignacionSeleccionada(e.target.value)}
              disabled={
                loading ||
                registrando ||
                asignaciones.length === 0 ||
                Boolean(resultado)
              }
            >
              {asignaciones.length === 0 ? (
                <option value="">No hay ambientes asignados</option>
              ) : (
                asignaciones.map((asignacion) => (
                  <option
                    key={asignacion.id_asignacion_ambiente}
                    value={asignacion.id_asignacion_ambiente}
                  >
                    {asignacion.ambiente?.nombre || "Ambiente sin nombre"}
                  </option>
                ))
              )}
            </select>
          </div>
        </div>
      </div>

      {esControlIngreso && puedeOperar && (
        <section className="card border-0 shadow-sm rounded-4 mb-3" aria-labelledby="estudiantes-asignados-titulo">
          <div className="card-header bg-white border-0 px-3 pt-3 pb-1 d-flex align-items-center justify-content-between gap-2">
            <h5 id="estudiantes-asignados-titulo" className="fw-bold mb-0">Estudiantes asignados</h5>
            {!cargandoEstudiantesAsignados && !errorEstudiantesAsignados && (
              <span className="badge text-bg-primary rounded-pill">{estudiantesAsignados.length}</span>
            )}
          </div>
          <div className="card-body pt-2">
            {cargandoEstudiantesAsignados ? (
              <p className="text-muted small mb-0" role="status">Cargando estudiantes del ambiente...</p>
            ) : errorEstudiantesAsignados ? (
              <p className="text-danger small mb-0" role="alert">{errorEstudiantesAsignados}</p>
            ) : estudiantesAsignados.length === 0 ? (
              <p className="text-muted small mb-0">No hay estudiantes asignados a este ambiente.</p>
            ) : (
              <ul className="list-group list-group-flush">
                {estudiantesAsignados.map((habilitacion) => {
                  const estudiante = habilitacion.estudiante || {};
                  const habilitado = String(habilitacion.estado || "").toUpperCase() === "HABILITADO";
                  return (
                    <li key={habilitacion.id_habilitacion} className="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
                      <div className="min-w-0">
                        <div className="fw-semibold text-break">{estudiante.nombre} {estudiante.apellido}</div>
                        <div className="text-muted small">
                          CI: {estudiante.ci || "—"} · SIS: {estudiante.codigo_universitario || "—"}
                          {habilitacion.id_asignacion_ambiente == null && " · Cualquier ambiente"}
                        </div>
                      </div>
                      <span className={`badge flex-shrink-0 ${habilitado ? "text-bg-success" : "text-bg-danger"}`}>
                        {habilitado ? "Habilitado" : "Inhabilitado"}
                      </span>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>
        </section>
      )}

      {avisoSuplantacion && (
        <div className="alert alert-success" role="status">Suplantación registrada en el historial disciplinario.</div>
      )}

      {errorAlerta && (
        <div
          className="alert alert-danger shadow-sm rounded-3 py-2 px-3 d-flex align-items-center mb-3"
          role="alert"
        >
          <i className="bi bi-exclamation-triangle-fill fs-5 me-2"></i>

          <div className="small fw-semibold flex-fill">{errorAlerta}</div>

          <button
            type="button"
            className="btn-close btn-sm"
            onClick={() => setErrorAlerta(null)}
            aria-label="Cerrar alerta"
          ></button>
        </div>
      )}

      {ingresoConfirmado && (
        <div
          className="alert alert-success shadow-sm rounded-3 py-2 px-3 mb-3"
          role="status"
          aria-live="polite"
        >
          <i className="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
          Ingreso Registrado Exitosamente
        </div>
      )}

      {/* Selector de modo y formulario de ingreso */}
      {!resultado ? (
        <div className="card border-0 shadow-sm rounded-4 overflow-hidden mb-3">
          <div
            className="btn-group w-100 p-2 bg-light border-bottom"
            role="group"
          >
            <button
              type="button"
              className={`btn py-2 fw-bold ${
                metodo === "qr" ? "btn-primary" : "btn-outline-secondary"
              }`}
              onClick={() => setMetodo("qr")}
              disabled={loading || registrando}
            >
              <i className="bi bi-qr-code-scan me-2"></i>
              Escanear QR
            </button>

            <button
              type="button"
              className={`btn py-2 fw-bold ${
                metodo === "ci_sis" ? "btn-primary" : "btn-outline-secondary"
              }`}
              onClick={() => {
                setMetodo("ci_sis");
                detenerCamara();
              }}
              disabled={loading || registrando}
            >
              <i className="bi bi-person-badge me-2"></i>
              C.I. / SIS
            </button>
          </div>
          <div className="card-body p-4">
            {metodo === "ci_sis" ? (
              <form onSubmit={handleVerificarDocumento}>
                <div className="mb-4 text-center">
                  <label className="form-label fw-bold text-dark fs-5 mb-2">
                    Ingrese {tipoDocumento === "CI" ? "C.I." : "Código SIS"}
                  </label>

                  <select
                    className="form-select form-select-lg mb-2"
                    aria-label="Tipo de documento"
                    value={tipoDocumento}
                    onChange={(e) => setTipoDocumento(e.target.value)}
                    disabled={loading}
                  >
                    <option value="CI">Cédula de identidad</option>
                    <option value="SIS">Código SIS</option>
                  </select>

                  <input
                    ref={inputIdentificadorRef}
                    type="text"
                    className="form-control form-control-lg text-center fs-4 fw-bold border-2"
                    placeholder={
                      tipoDocumento === "CI" ? "Ej. 1234567" : "Ej. 202000001"
                    }
                    value={identificador}
                    onChange={(e) => setIdentificador(e.target.value)}
                    autoFocus
                    inputMode="numeric"
                    disabled={loading}
                  />

                  <small className="text-muted d-block mt-2">
                    Seleccione el tipo de documento para validar la
                    identificación. Admite búsqueda por carnet de identidad o
                    código universitario SIS.
                  </small>
                </div>

                <button
                  type="submit"
                  className="btn btn-primary btn-lg w-100 py-3 fw-bold shadow-sm"
                  disabled={loading || !puedeOperar}
                >
                  {loading ? (
                    <>
                      <span
                        className="spinner-border spinner-border-sm me-2"
                        role="status"
                      ></span>
                      Verificando...
                    </>
                  ) : (
                    <>
                      <i className="bi bi-search me-2"></i>
                      Verificar Estudiante
                    </>
                  )}
                </button>
              </form>
            ) : (
              <div>
                {errorCamara && (
                  <div className="alert alert-warning py-2 small mb-3">
                    <i className="bi bi-camera-video-off me-2"></i>
                    {errorCamara}
                  </div>
                )}

                {!camaraActiva ? (
                  <div className="text-center py-4">
                    <div className="mb-3">
                      <i className="bi bi-qr-code fs-1 text-primary opacity-75"></i>
                    </div>

                    <button
                      type="button"
                      className="btn btn-primary btn-lg w-100 py-3 fw-bold mb-3 shadow-sm"
                      onClick={iniciarCamara}
                      disabled={loading || !puedeOperar}
                    >
                      <i className="bi bi-camera-fill me-2"></i>
                      Activar Cámara del Celular
                    </button>

                    <p className="small text-muted mb-0">
                      O pegue/ingrese el token QR a continuación:
                    </p>
                  </div>
                ) : (
                  <div className="text-center mb-3">
                    <QrScanner
                      onResult={(codigo) => handleVerificarQr(codigo)}
                      onError={(error) => {
                        console.error("Error del escáner QR:", error);
                        setErrorCamara(
                          error?.message || "No se pudo utilizar la cámara.",
                        );
                      }}
                    />

                    <button
                      type="button"
                      className="btn btn-outline-danger btn-sm w-100 fw-semibold mt-3"
                      onClick={detenerCamara}
                      disabled={loading}
                    >
                      <i className="bi bi-stop-circle me-1"></i>
                      Detener Cámara
                    </button>
                  </div>
                )}

                {/* Input manual de token QR */}
                <div className="mt-3 pt-3 border-top">
                  <label className="form-label small fw-semibold text-muted">
                    Token / Código QR:
                  </label>

                  <div className="input-group">
                    <input
                      type="text"
                      className="form-control"
                      placeholder="Pegar token QR o escanear con lector..."
                      value={tokenQr}
                      onChange={(e) => setTokenQr(e.target.value)}
                      disabled={loading}
                    />

                    <button
                      className="btn btn-outline-primary fw-semibold"
                      type="button"
                      onClick={() => handleVerificarQr()}
                      disabled={loading || !puedeOperar}
                    >
                      Verificar
                    </button>
                  </div>
                </div>
              </div>
            )}
          </div>
        </div>
      ) : (
        <div>
          {verificacionLocal && <div className="alert alert-warning py-2" role="status">Verificación local: el ingreso quedará en el historial del dispositivo y se sincronizará al recuperar conexión.</div>}
          {/* Tarjeta principal, excepto cuando se muestra el modal ámbar */}
          {!mostrarModalAmbiente && (
            <StudentCard
              habilitacion={resultado.habilitacion}
              estudiante={resultado.estudiante}
              antecedentesDisciplinarios={resultado.antecedentesDisciplinarios}
              fechaHora={
                resultado.ingreso?.fecha_hora ||
                resultado.fecha_hora ||
                resultado.fecha_consulta ||
                resultado.timestamp
              }
              onConfirmarIngreso={() => handleConfirmarIngreso()}
              confirmandoIngreso={confirmandoIngreso}
              ingresoConfirmado={ingresoConfirmado}
              examenSeleccionado={examenActivo}
              examen={resultado.examen}
              onSiguiente={handleSiguienteEstudiante}
              onVerMotivo={() => setMostrarModalMotivo(true)}
              onReportarSuplantacion={resultado.confirmacionSuplantacion
                ? () => setConfirmarSuplantacion(true)
                : undefined}
            />
          )}

          {confirmarSuplantacion && resultado.confirmacionSuplantacion && (
            <FormularioDecision
              modal titulo="Confirmar suplantación de identidad"
              detalle={`La decisión quedará en el historial disciplinario de ${resultado.estudiante.nombre} ${resultado.estudiante.apellido}. Confirma solo si verificaste que esta persona intentó hacerse pasar por otra.`}
              campo="descripcion" etiqueta="Describe qué evidencia verificaste" limite={500}
              ruta="/verificaciones/suplantacion"
              datosAdicionales={{ confirmacion: resultado.confirmacionSuplantacion }}
              textoGuardar="Confirmar suplantación"
              onClose={() => setConfirmarSuplantacion(false)}
              onSaved={() => {
                handleSiguienteEstudiante();
                setAvisoSuplantacion(true);
              }}
            />
          )}

          {dobleIngreso && (
            <div
              className="alert alert-danger rounded-4 shadow-sm"
              role="alert"
            >
              <h5 className="fw-bold">
                <i className="bi bi-exclamation-octagon-fill me-2"></i>
                DOBLE INGRESO DETECTADO
              </h5>

              <p className="mb-2">{dobleIngreso.mensaje}</p>

              {dobleIngreso.fechaHora && (
                <p className="fw-bold mb-3">
                  Primer ingreso registrado:{" "}
                  {new Date(dobleIngreso.fechaHora).toLocaleString("es-BO")}
                </p>
              )}

              <button
                type="button"
                className="btn btn-danger w-100 fw-bold"
                onClick={handleContinuarEscaneando}
              >
                <i className="bi bi-arrow-repeat me-2"></i>
                Aceptar / Continuar escaneando
              </button>
            </div>
          )}

          <MotivoInhabilitacionModal
            isOpen={mostrarModalMotivo}
            onClose={() => setMostrarModalMotivo(false)}
            motivo={resultado.habilitacion?.motivo}
            estado={resultado.habilitacion?.estado}
            estudiante={resultado.estudiante}
          />

          {/* HU-180: Modal Ámbar */}
          <ModalAmbienteIncorrecto
            isOpen={mostrarModalAmbiente}
            onClose={handleSiguienteEstudiante}
            ambienteAsignado={ambienteAsignado}
            estudiante={resultado.estudiante}
          />
        </div>
      )}
      <IngresosSesion ingresos={ingresosSesion} examenSeleccionado={examenSeleccionado} onExpulsionActualizada={(data) => setIngresosSesion((lista) => lista.map((item) => Number(item.id_ingreso) === Number(data.id_ingreso) ? { ...item, estado: 'EXPULSADO', expulsion: data } : item))} />
    </div>
  );
}
