import { useState } from "react";
import api from "../services/api";

export default function ReenviarConfirmacion({ idUsuario }) {
  const [enviando, setEnviando] = useState(false);
  const [resultado, setResultado] = useState(null);

  async function reenviar() {
    setEnviando(true);
    setResultado(null);
    try {
      const { data } = await api.post(`/cuentas/${idUsuario}/reenviar-confirmacion`);
      setResultado({ mensaje: data.message, error: false });
    } catch (error) {
      setResultado({
        mensaje: error.response?.status === 429
          ? "Espera un momento antes de volver a reenviar."
          : error.response?.data?.message || "No se pudo reenviar el correo.",
        error: true,
      });
    } finally {
      setEnviando(false);
    }
  }

  return (
    <div>
      <button type="button" className="btn btn-sm btn-outline-secondary" disabled={enviando} onClick={reenviar}>
        {enviando ? "Enviando…" : "Reenviar confirmación"}
      </button>
      {resultado && (
        <div className={resultado.error ? "small text-danger" : "small text-muted"} role={resultado.error ? "alert" : "status"}>
          {resultado.mensaje}
        </div>
      )}
    </div>
  );
}
