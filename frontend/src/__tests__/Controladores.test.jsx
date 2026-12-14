import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

const { mockGet, mockPost, mockPatch, mockDelete } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPost: vi.fn(),
  mockPatch: vi.fn(),
  mockDelete: vi.fn(),
}));

vi.mock('../services/api', () => ({ default: {
  get: mockGet,
  post: mockPost,
  patch: mockPatch,
  delete: mockDelete,
} }));

import Controladores from '../pages/Controladores';

describe('Personal de control de ingreso', () => {
  beforeEach(() => {
    localStorage.clear();
    mockGet.mockReset();
    mockPost.mockReset();
    mockPatch.mockReset();
    mockDelete.mockReset();
  });

  afterEach(() => cleanup());

  it('permite al docente crear personal sin enviar un rol controlado por el cliente', async () => {
    localStorage.setItem('usuario', JSON.stringify({ rol: 'DOCENTE' }));
    mockGet.mockResolvedValue({ data: { data: [{
      id_usuario: 5,
      nombre: 'Ana',
      apellido: 'Paredes',
      correo: 'ana@umss.edu.bo',
      username: 'ana_control',
      estado: 'ACTIVO',
      asignaciones_controlador_count: 0,
    }] } });
    mockPost.mockResolvedValue({ data: {
      message: 'Personal de control creado correctamente.',
      usuario: {
        id_usuario: 6, nombre: 'Luis', apellido: 'Vega', correo: 'luis@umss.edu.bo',
        username: 'luis_vega', estado: 'ACTIVO', asignaciones_controlador_count: 0,
      },
    } });
    render(<MemoryRouter><Controladores /></MemoryRouter>);

    expect(await screen.findByText('Ana Paredes')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Nuevo controlador' }));
    fireEvent.change(screen.getByLabelText('Nombre'), { target: { value: 'Luis' } });
    fireEvent.change(screen.getByLabelText('Apellido'), { target: { value: 'Vega' } });
    fireEvent.change(screen.getByLabelText('Correo electrónico'), { target: { value: 'luis@umss.edu.bo' } });
    fireEvent.change(screen.getByLabelText('Usuario'), { target: { value: 'luis_vega' } });
    fireEvent.change(screen.getByLabelText('Contraseña inicial'), { target: { value: 'Inicial2026' } });
    fireEvent.click(screen.getByRole('button', { name: 'Crear controlador' }));

    await waitFor(() => expect(mockPost).toHaveBeenCalledWith('/docente/controladores', {
      nombre: 'Luis', apellido: 'Vega', correo: 'luis@umss.edu.bo', username: 'luis_vega',
      password: 'Inicial2026',
    }));
    expect(mockPost.mock.calls[0][1]).not.toHaveProperty('id_rol');
    expect(await screen.findByText('Luis Vega')).toBeInTheDocument();
  });

  it('permite al administrador abrir las asignaciones de cualquier examen', async () => {
    localStorage.setItem('usuario', JSON.stringify({ rol: 'ADMINISTRADOR' }));
    mockGet.mockImplementation((url, config) => {
      if (url === '/controladores/examenes' && config?.params?.page === 1) return Promise.resolve({ data: {
        data: [{
          id_examen: 8,
          nombre: 'Parcial general',
          fecha: '2027-11-11T00:00:00.000000Z',
          hora_inicio: '09:00:00',
          estado: 'PROGRAMADO',
          asignatura: { nombre: 'Álgebra' },
        }],
        last_page: 2,
      } });
      if (url === '/controladores/examenes' && config?.params?.page === 2) return Promise.resolve({ data: {
        data: [{
          id_examen: 9,
          nombre: 'Final general',
          fecha: '2026-12-20',
          hora_inicio: '12:00:00',
          estado: 'PROGRAMADO',
          asignatura: { nombre: 'Cálculo' },
        }],
        last_page: 2,
      } });
      if (url === '/examenes/8/controladores') return Promise.resolve({ data: { data: [], ambientes: [] } });
      if (url === '/examenes/8/controladores/candidatos') return Promise.resolve({ data: { data: [] } });
      return Promise.resolve({ data: [] });
    });
    render(<MemoryRouter><Controladores /></MemoryRouter>);

    await screen.findByText('Parcial general');
    expect(screen.getByText('11/11/2027')).toBeInTheDocument();
    expect(await screen.findByText('Final general')).toBeInTheDocument();
    expect(screen.getByText('20/12/2026')).toBeInTheDocument();
    fireEvent.click(screen.getAllByRole('button', { name: 'Ver / gestionar asignaciones' })[0]);
    expect(await screen.findByRole('heading', { name: 'Controladores del examen' })).toBeInTheDocument();
    expect(mockGet).toHaveBeenCalledWith('/controladores/examenes', { params: { per_page: 100, page: 2 } });
    await waitFor(() => expect(mockGet).toHaveBeenCalledWith('/examenes/8/controladores/candidatos'));
  });
});
