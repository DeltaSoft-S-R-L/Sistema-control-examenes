import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Incidencias from '../pages/Incidencias';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

describe('Incidencias para controladores de sala', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.setItem('usuario', JSON.stringify({ rol: 'CONTROL_INGRESO' }));
    api.get.mockImplementation((url) => {
      if (url === '/examenes') {
        return Promise.resolve({ data: { data: [{
          id_examen: 45,
          nombre: 'Parcial de prueba',
          fecha: '2026-12-15',
          asignaciones_ambiente: [{
            id_asignacion_ambiente: 901,
            id_ambiente: 21,
            ambiente: { nombre: 'Aula asignada', codigo: 'A-21' },
          }],
        }] } });
      }
      return Promise.resolve({ data: { data: [], last_page: 1 } });
    });
    api.post.mockResolvedValue({ data: {} });
  });

  it('pide una sala asignada y envía su id al registrar una incidencia', async () => {
    const user = userEvent.setup();
    render(<Incidencias />);

    const examen = await screen.findByLabelText('Examen *');
    await user.selectOptions(examen, '45');
    await user.selectOptions(screen.getByLabelText('Tipo *'), 'OTRO');

    const sala = screen.getByLabelText('Ambiente asignado *');
    expect(sala).toBeRequired();
    await user.selectOptions(sala, '901');
    await user.type(screen.getByLabelText(/Motivo y respaldo/), 'Observación en el aula.');
    await user.click(screen.getByRole('button', { name: 'Registrar incidencia' }));

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/incidencias', expect.objectContaining({
      id_examen: 45,
      id_asignacion_ambiente: 901,
      tipo: 'OTRO',
      descripcion: 'Observación en el aula.',
    })));
  });
});
