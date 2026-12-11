import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const { mockGet, mockPatch } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPatch: vi.fn(),
}));

vi.mock('../services/api', () => ({ default: { get: mockGet, patch: mockPatch } }));

import Ambientes from '../pages/Ambientes';

describe('Estado automático de ambientes', () => {
  beforeEach(() => {
    localStorage.clear();
    mockGet.mockReset();
    mockPatch.mockReset();
  });

  it('distingue ocupación temporal y permite al administrador marcar mantenimiento', async () => {
    localStorage.setItem('usuario', JSON.stringify({ rol: 'ADMINISTRADOR' }));
    const disponible = {
      id_ambiente: 4,
      codigo: 'A-04',
      nombre: 'Aula Central',
      capacidad: 30,
      estado: 'OCUPADO',
      estado_administrativo: 'DISPONIBLE',
      asientos_disponibles: 0,
    };
    mockGet.mockResolvedValue({ data: [disponible] });
    mockPatch.mockResolvedValue({ data: {
      ...disponible,
      estado: 'NO_DISPONIBLE',
      estado_administrativo: 'NO_DISPONIBLE',
    } });

    render(<Ambientes />);
    expect(await screen.findByText('OCUPADO')).toBeInTheDocument();
    expect(screen.getByText(/Ocupación temporal por examen en curso/)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Marcar mantenimiento' }));
    await waitFor(() => expect(mockPatch).toHaveBeenCalledWith('/ambientes/4', {
      estado_administrativo: 'NO_DISPONIBLE',
    }));
    expect(await screen.findByText(/Deshabilitado administrativamente/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Habilitar ambiente' })).toBeInTheDocument();
  });
});
