import { useEffect, useId, useRef, useState } from 'react';
import api from '../services/api';

export default function FormularioDecision({ titulo, detalle, campo, etiqueta, limite, ruta, onClose, onSaved, modal = false, datosAdicionales, textoGuardar = 'Guardar' }) {
  const id = useId();
  const dialogoRef = useRef(null);
  const [valor, setValor] = useState('');
  const [error, setError] = useState('');
  const [guardando, setGuardando] = useState(false);

  useEffect(() => {
    const dialogo = dialogoRef.current;
    if (!dialogo) return;

    dialogo.showModal();
    return () => dialogo.close();
  }, []);

  async function guardar(event) {
    event.preventDefault();
    setError('');
    setGuardando(true);
    try {
      await api.post(ruta, { ...datosAdicionales, [campo]: valor.trim() });
      onSaved();
    } catch (err) {
      setError(err.response?.data?.errors?.[campo]?.[0]
        || err.response?.data?.message || 'No se pudo guardar la decisión.');
    } finally {
      setGuardando(false);
    }
  }

  const formulario = (
    <form className={modal ? 'modal-content' : 'card card-body mb-3'}
      aria-labelledby={`${id}-titulo`} onSubmit={guardar}>
      <header className={modal ? 'modal-header' : undefined}>
        <h3 className={modal ? 'modal-title fs-5 fw-bold' : 'h5'} id={`${id}-titulo`}>{titulo}</h3>
        {modal && <button type="button" className="btn-close" aria-label="Cerrar"
          disabled={guardando} onClick={onClose} />}
      </header>
      <div className={modal ? 'modal-body' : undefined}>
        <p className="mb-2">{detalle}</p>
        <label className={modal ? 'form-label fw-semibold' : 'form-label'} htmlFor={id}>{etiqueta}</label>
        <textarea id={id} className={modal ? 'form-control' : 'form-control mb-2'} rows={modal ? 4 : 3}
          required maxLength={limite}
          value={valor} onChange={(event) => setValor(event.target.value)} disabled={guardando} />
        {modal && <div className="form-text text-end">{valor.length}/{limite}</div>}
        {error && <p role="alert" className="text-danger">{error}</p>}
      </div>
      <div className={modal ? 'modal-footer' : 'd-flex gap-2'}>
        <button type="submit" className={modal ? 'btn btn-primary order-1' : 'btn btn-primary'}
          disabled={guardando || !valor.trim()}>{guardando ? 'Guardando…' : textoGuardar}</button>
        <button type="button" className={modal ? 'btn btn-outline-secondary' : 'btn btn-secondary'}
          disabled={guardando} onClick={onClose}>Cancelar</button>
      </div>
    </form>
  );

  if (!modal) return formulario;

  return (
    <dialog ref={dialogoRef} className="border-0 p-0 rounded-4 shadow w-100"
      style={{ maxWidth: 'min(500px, calc(100% - 1rem))' }} aria-labelledby={`${id}-titulo`}
      onCancel={(event) => {
        event.preventDefault();
        if (!guardando) onClose();
      }}>
      <div className="modal d-block position-static h-auto overflow-visible">
        {formulario}
      </div>
    </dialog>
  );
}
