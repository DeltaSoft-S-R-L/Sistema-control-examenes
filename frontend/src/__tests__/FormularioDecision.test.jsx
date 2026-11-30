import { expect, it, vi } from 'vitest';
import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import FormularioDecision from '../components/FormularioDecision';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { post: vi.fn() } }));

// jsdom does not implement the native dialog methods.
HTMLDialogElement.prototype.showModal ??= function () { this.open = true; };
HTMLDialogElement.prototype.close ??= function () { this.open = false; };

it('requiere un motivo y permite corregir el envío tras un error de la API', async () => {
  const user = userEvent.setup();
  const onSaved = vi.fn();
  const ruta = '/habilitaciones/1/autorizacion-excepcional';
  api.post.mockRejectedValueOnce({ response: { data: { message: 'Revise el motivo.' } } });
  api.post.mockResolvedValueOnce({});

  render(<FormularioDecision titulo="Autorizar excepción" detalle="Ana Pérez"
    campo="motivo" etiqueta="Motivo" limite={500} ruta={ruta} onSaved={onSaved} />);

  const guardar = screen.getByRole('button', { name: 'Guardar' });
  expect(guardar).toBeDisabled();
  await user.type(screen.getByLabelText('Motivo'), ' Documentación verificada ');
  await user.click(guardar);
  expect(await screen.findByRole('alert')).toHaveTextContent('Revise el motivo.');
  expect(onSaved).not.toHaveBeenCalled();

  await user.click(guardar);
  expect(api.post).toHaveBeenLastCalledWith(ruta, { motivo: 'Documentación verificada' });
  expect(onSaved).toHaveBeenCalledOnce();
});

it('presenta la autorización en un diálogo y permite cancelarla', async () => {
  const user = userEvent.setup();
  const onClose = vi.fn();

  render(<FormularioDecision modal titulo="Autorizar excepción" detalle="Ana Pérez"
    campo="motivo" etiqueta="Motivo" limite={500} ruta="/habilitaciones/1/autorizacion-excepcional"
    onClose={onClose} />);

  const dialogo = screen.getByRole('dialog', { name: 'Autorizar excepción' });
  expect(dialogo).toHaveAttribute('open');
  expect(within(dialogo).getByText('Ana Pérez')).toBeVisible();
  await user.click(within(dialogo).getByRole('button', { name: 'Cancelar' }));
  fireEvent(dialogo, new Event('cancel', { cancelable: true }));
  expect(onClose).toHaveBeenCalledTimes(2);
});
