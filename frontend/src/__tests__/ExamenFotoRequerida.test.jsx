import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { mockGet, mockPost, mockPut } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPost: vi.fn(),
  mockPut: vi.fn(),
}));

vi.mock('../services/api', () => ({
  default: {
    get: mockGet,
    post: mockPost,
    put: mockPut,
  },
}));

import NuevoExamenModal from '../components/examenes/NuevoExamenModal';
import EditarExamenModal from '../components/examenes/EditarExamenModal';

describe('requisito de fotografía del examen', () => {
  beforeEach(() => {
    mockGet.mockReset();
    mockPost.mockReset().mockResolvedValue({ data: {} });
    mockPut.mockReset().mockResolvedValue({ data: {} });
    mockGet.mockImplementation((path) => {
      if (path === '/asignaturas') {
        return Promise.resolve({ data: [{ id_asignatura: 3, codigo: 'MAT-03', nombre: 'Materia tres' }] });
      }
      if (path === '/ambientes') return Promise.resolve({ data: [] });
      return Promise.resolve({ data: [] });
    });
  });

  afterEach(() => cleanup());

  it('guarda el requisito al crear un examen', async () => {
    const { container } = render(<NuevoExamenModal isOpen onClose={vi.fn()} onSuccess={vi.fn()} />);
    const cambiarCampo = (selector, value) => fireEvent.change(container.querySelector(selector), { target: { value } });

    cambiarCampo('input[name="nombre"]', 'Parcial de fotografía');
    cambiarCampo('select[name="id_asignatura"]', '3');
    cambiarCampo('input[name="fecha"]', '2099-12-31');
    cambiarCampo('input[name="hora_inicio"]', '08:00');
    fireEvent.click(await screen.findByRole('switch', { name: 'Exigir fotografía válida para este examen' }));
    fireEvent.submit(container.querySelector('form'));

    await waitFor(() => expect(mockPost).toHaveBeenCalledWith(
      '/examenes',
      expect.objectContaining({ requiere_foto: true }),
    ));
  });

  it('carga y permite cambiar el requisito al editar un examen', async () => {
    const examen = {
      id_examen: 7,
      id_asignatura: 3,
      nombre: 'Parcial de fotografía',
      fecha: '2099-12-31',
      hora_inicio: '08:00:00',
      duracion_minutos: 90,
      estado: 'PROGRAMADO',
      requiere_foto: true,
      asignaciones_ambiente: [],
    };

    render(<EditarExamenModal isOpen examen={examen} onClose={vi.fn()} onSuccess={vi.fn()} />);
    const requisito = await screen.findByRole('switch', { name: 'Exigir fotografía válida para este examen' });
    expect(requisito).toBeChecked();
    fireEvent.click(requisito);
    fireEvent.click(screen.getByRole('button', { name: /Guardar Cambios/ }));

    await waitFor(() => expect(mockPut).toHaveBeenCalledWith(
      '/examenes/7',
      expect.objectContaining({ requiere_foto: false }),
    ));
  });
});
