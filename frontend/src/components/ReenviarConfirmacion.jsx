import { useState } from "react";
import api from "../services/api";

export default function ReenviarConfirmacion({ idUsuario, onExito, onError }) {
  const [enviando, setEnviando] = useState(false);

  async function reenviar() {
    setEnviando(true);
    onExito("");
    onError("");
    try {
      const { data } = await api.post(`/cuentas/${idUsuario}/reenviar-confirmacion`);
      onExito(data.message);
    } catch (error) {
      onError(error.response?.status === 429
        ? "Espera un momento antes de volver a reenviar."
        : error.response?.data?.message || "No se pudo reenviar el correo.");
    } finally {
      setEnviando(false);
    }
  }

  return (
    <button
      type="button"
      className="btn btn-sm btn-outline-secondary btn-icono-tabla"
      aria-label="Reenviar confirmación"
      title="Reenviar confirmación"
      disabled={enviando}
      aria-busy={enviando}
      onClick={reenviar}
    >
      {enviando
        ? <span className="spinner-border spinner-border-sm" aria-hidden="true" />
        : <i className="bi bi-envelope-arrow-up" aria-hidden="true" />}
    </button>
  );
}
