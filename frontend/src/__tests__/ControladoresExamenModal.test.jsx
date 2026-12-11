import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import ControladoresExamenModal from '../components/examenes/ControladoresExamenModal';
import api from '../services/api';

vi.mock('../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('ControladoresExamenModal', () => {
  let asignaciones;
  const candidatos = [
    { id_usuario: 11, nombre: 'Ana', apellido: 'Ríos', correo: 'ana@example.com', disponible: true },
    { id_usuario: 12, nombre: 'Luis', apellido: 'Vega', correo: 'luis@example.com', disponible: true },
    {
      id_usuario: 13,
      nombre: 'Juan',
      apellido: 'Paz',
      correo: 'juan@example.com',
      disponible: false,
      motivo_no_disponible: 'Tiene otra asignación que se superpone con este horario.',
      conflicto_horario: { fecha: '2026-12-15', hora_inicio: '08:30', fecha_fin: '2026-12-15', hora_fin: '10:00' },
    },
  ];
  const ambientes = [
    { id_asignacion_ambiente: 10, id_ambiente: 1, ambiente: { nombre: 'Aula A', codigo: 'A-01' } },
    { id_asignacion_ambiente: 20, id_ambiente: 2, ambiente: { nombre: 'Aula B', codigo: 'B-02' } },
  ];

  beforeEach(() => {
    vi.clearAllMocks();
    asignaciones = [];
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    api.get.mockImplementation((url) => url.endsWith('/candidatos')
      ? Promise.resolve({ data: { data: candidatos } })
      : Promise.resolve({ data: { data: asignaciones, ambientes } }));
    api.post.mockImplementation((_url, payload) => {
      const usuario = candidatos.find((item) => item.id_usuario === payload.id_usuario);
      const asignacionAmbiente = ambientes.find((item) => item.id_asignacion_ambiente === payload.id_asignacion_ambiente);
      asignaciones = [{ id_controlador_examen: 31, ...payload, usuario, asignacion_ambiente: asignacionAmbiente }];
      return Promise.resolve({ data: {} });
    });
    api.patch.mockImplementation((_url, payload) => {
      const usuario = candidatos.find((item) => item.id_usuario === payload.id_usuario);
      const asignacionAmbiente = ambientes.find((item) => item.id_asignacion_ambiente === payload.id_asignacion_ambiente);
      asignaciones = [{ ...asignaciones[0], ...payload, usuario, asignacion_ambiente: asignacionAmbiente }];
      return Promise.resolve({ data: {} });
    });
    api.delete.mockImplementation(() => {
      asignaciones = [];
      return Promise.resolve({ data: {} });
    });
  });

  it('permite agregar, cambiar y retirar controladores desde el examen seleccionado', async () => {
    const user = userEvent.setup();
    render(
      <ControladoresExamenModal
        isOpen
        examen={{ id_examen: 7, nombre: 'Parcial de Sistemas', asignatura: { nombre: 'Sistemas' } }}
        onClose={vi.fn()}
      />,
    );

    const selectorAula = await screen.findByLabelText('Aula de destino');
    await user.selectOptions(selectorAula, '10');
    const selectorNuevo = screen.getByLabelText('Agregar controlador');
    expect(screen.getByRole('option', { name: /No disponible · Paz, Juan.*08:30–10:00/ })).toBeDisabled();
    expect(screen.getByText(/Juan Paz \(2026-12-15 08:30–10:00\)/)).toBeInTheDocument();
    await user.selectOptions(selectorNuevo, '11');
    await user.click(screen.getByRole('button', { name: /Agregar/i }));

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/examenes/7/controladores', {
      id_usuario: 11,
      id_asignacion_ambiente: 10,
    }));
    expect(await screen.findByText('ana@example.com')).toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('Modificar controlador'), '12');
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith(
      '/examenes/7/controladores/31',
      { id_usuario: 12, id_asignacion_ambiente: 10 },
    ));

    await user.selectOptions(screen.getByLabelText('Aula del controlador Luis Vega'), '20');
    await waitFor(() => expect(api.patch).toHaveBeenLastCalledWith(
      '/examenes/7/controladores/31',
      { id_usuario: 12, id_asignacion_ambiente: 20 },
    ));

    await user.click(await screen.findByRole('button', { name: /Retirar Luis Vega/i }));
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/examenes/7/controladores/31'));
    expect(await screen.findByText(/Aún no hay controladores asignados/i)).toBeInTheDocument();
    expect(window.confirm).toHaveBeenCalledTimes(1);
  });
});
