import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

const { mockGet, mockPost } = vi.hoisted(() => ({ mockGet: vi.fn(), mockPost: vi.fn() }));

vi.mock('../services/api', () => ({
  default: {
    get: mockGet,
    post: mockPost,
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

import Usuarios from '../pages/Usuarios';

describe('filtros académicos de usuarios', () => {
  beforeEach(() => {
    mockGet.mockReset();
    mockPost.mockReset();
    mockGet.mockImplementation((path, config) => {
      if (path === '/roles') {
        return Promise.resolve({ data: [
          { id_rol: 1, nombre: 'ADMINISTRADOR' },
          { id_rol: 2, nombre: 'DOCENTE' },
          { id_rol: 3, nombre: 'CONTROL_INGRESO' },
        ] });
      }
      if (path === '/facultades') {
        return Promise.resolve({ data: [{ id_facultad: 1, nombre: 'Tecnología' }] });
      }
      if (path === '/carreras' && String(config?.params?.id_facultad) === '1') {
        return Promise.resolve({ data: [{ id_carrera: 10, id_facultad: 1, nombre: 'Informática' }] });
      }
      if (path === '/asignaturas' && String(config?.params?.id_carrera) === '10') {
        return Promise.resolve({ data: [{ id_asignatura: 100, codigo: 'INF-100', nombre: 'Programación' }] });
      }
      if (path.startsWith('/usuarios?')) {
        return Promise.resolve({ data: { data: [], last_page: 1, total: 0 } });
      }
      return Promise.resolve({ data: [] });
    });
  });

  afterEach(() => cleanup());

  it('muestra un icono accesible para reenviar y mantiene el aviso fuera de las acciones', async () => {
    const cargar = mockGet.getMockImplementation();
    mockGet.mockImplementation((path, config) => path.startsWith('/usuarios?')
      ? Promise.resolve({ data: { last_page: 1, total: 1, data: [{
        id_usuario: 7, nombre: 'Ana', apellido: 'Docente', correo: 'docente@example.test',
        username: 'ana', rol: { nombre: 'DOCENTE' }, estado: 'ACTIVO',
      }] } })
      : cargar(path, config));
    mockPost.mockResolvedValue({ data: { message: 'Confirmación reenviada.' } });

    render(<MemoryRouter><Usuarios /></MemoryRouter>);
    const acciones = await screen.findByRole('group', { name: 'Acciones del usuario' });
    const reenviar = within(acciones).getByRole('button', { name: 'Reenviar confirmación' });
    expect(reenviar).toHaveTextContent(/^$/);
    expect(within(acciones).getAllByRole('button')).toHaveLength(6);

    fireEvent.click(reenviar);
    const aviso = await screen.findByText('Confirmación reenviada.');
    expect(acciones).not.toContainElement(aviso);
    expect(mockPost).toHaveBeenCalledWith('/cuentas/7/reenviar-confirmacion');
  });

  it.each(['2', '3'])('envía los filtros académicos y de búsqueda para el rol %s', async (rol) => {
    render(<MemoryRouter><Usuarios /></MemoryRouter>);

    fireEvent.change(await screen.findByLabelText('Filtrar por rol'), { target: { value: rol } });
    const facultad = await screen.findByLabelText('Facultad');
    fireEvent.change(facultad, { target: { value: '1' } });

    const carrera = await screen.findByLabelText('Carrera');
    await waitFor(() => expect(carrera).not.toBeDisabled());
    fireEvent.change(carrera, { target: { value: '10' } });

    const asignatura = await screen.findByLabelText('Asignatura');
    await waitFor(() => expect(asignatura).not.toBeDisabled());
    fireEvent.change(asignatura, { target: { value: '100' } });

    fireEvent.change(screen.getByLabelText('Buscar usuarios por nombre o apellido'), {
      target: { value: 'Quispe' },
    });

    await waitFor(() => {
      const llamada = mockGet.mock.calls.find(([path]) => {
        if (!path.startsWith('/usuarios?')) return false;
        const params = new URLSearchParams(path.split('?')[1]);
        return params.get('buscar') === 'Quispe'
          && params.get('rol') === rol
          && params.get('id_facultad') === '1'
          && params.get('id_carrera') === '10'
          && params.get('id_asignatura') === '100';
      });
      expect(llamada).toBeDefined();
    }, { timeout: 2000 });
  });
});
