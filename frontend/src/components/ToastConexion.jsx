import { useEffect, useState } from 'react';

export default function ToastConexion() {
  const [notificacion, setNotificacion] = useState(() => (
    navigator.onLine ? null : { online: false, id: 1 }
  ));

  useEffect(() => {
    let secuencia = 1;
    let temporizador;
    const notificar = (online) => {
      secuencia += 1;
      setNotificacion({ online, id: secuencia });
      window.clearTimeout(temporizador);
      temporizador = window.setTimeout(() => setNotificacion(null), 6000);
    };
    const recuperar = () => notificar(true);
    const desconectar = () => notificar(false);
    window.addEventListener('online', recuperar);
    window.addEventListener('offline', desconectar);
    return () => {
      window.removeEventListener('online', recuperar);
      window.removeEventListener('offline', desconectar);
      window.clearTimeout(temporizador);
    };
  }, []);

  if (!notificacion) return null;
  const { online, id } = notificacion;

  return (
    <div className="toast-container position-fixed bottom-0 end-0 p-3" style={{ zIndex: 1090 }}>
      <div key={id} className={`toast show border-0 shadow ${online ? 'text-bg-success' : 'text-bg-dark'}`} role="status" aria-live="polite" aria-atomic="true">
        <div className="d-flex align-items-center">
          <div className="toast-body d-flex align-items-center gap-2">
            <i className={`bi ${online ? 'bi-wifi' : 'bi-wifi-off'} fs-5`} aria-hidden="true" />
            <span>{online ? 'Conexión recuperada. Sincronizando registros pendientes…' : 'Sin conexión. Los ingresos quedarán guardados en este dispositivo.'}</span>
          </div>
          <button type="button" className={`btn-close ${online ? 'btn-close-white' : 'btn-close-white'} me-2 m-auto`} aria-label="Cerrar" onClick={() => setNotificacion(null)} />
        </div>
      </div>
    </div>
  );
}
