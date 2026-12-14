import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';

const { mockGet, mockPost } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPost: vi.fn(),
}));
vi.mock('../services/api', () => ({
  default: {
    get: mockGet,
    post: mockPost,
  },
}));

import App from '../App';
import ProtectedRoute from '../components/ProtectedRoute';
import { ROLES } from '../utils/auth';

describe('sesión y rutas protegidas', () => {
  beforeEach(() => {
    localStorage.clear();
    mockGet.mockReset();
    mockPost.mockReset();
    window.history.replaceState({}, '', '/');
  });

  afterEach(() => {
    cleanup();
  });

  it('recupera el perfil del servidor y muestra el panel tras una sesión en caché', async () => {
    localStorage.setItem('token', 'token-de-prueba');
    localStorage.setItem('usuario', JSON.stringify({ nombre: 'Usuario antiguo' }));
    mockGet.mockImplementation((path) => {
      if (path === '/me') {
        return Promise.resolve({
          data: {
            id: 10,
            nombre: 'Ana',
            apellido: 'Prueba',
            rol: ROLES.DOCENTE,
          },
        });
      }

      return Promise.resolve({ data: [] });
    });

    render(<App />);

    expect(await screen.findByText('Panel docente')).toBeInTheDocument();
    expect(screen.getAllByText('DOCENTE').length).toBeGreaterThan(0);
    expect(screen.getByRole('link', { name: /control de ingreso/i })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /incidencias/i })).toBeInTheDocument();
    expect(mockGet).toHaveBeenCalledWith('/me');
    expect(JSON.parse(localStorage.getItem('usuario')).rol).toBe(ROLES.DOCENTE);
  });

  it('traduce el rol OPERADOR de la base local al módulo de control de ingreso', async () => {
    localStorage.setItem('token', 'token-de-prueba');
    mockGet.mockImplementation((path) => {
      if (path === '/me') {
        return Promise.resolve({
          data: { usuario: { nombre: 'Operador', rol: 'OPERADOR' } },
        });
      }

      return Promise.resolve({ data: [] });
    });

    render(<App />);

    expect(await screen.findByText('Panel de control de ingreso')).toBeInTheDocument();
    expect(screen.getAllByText(ROLES.CONTROL_INGRESO).length).toBeGreaterThan(0);
  });

  it('entra al panel administrador con el formato de perfil user/role', async () => {
    window.history.replaceState({}, '', '/login');
    mockPost.mockResolvedValue({
      data: {
        token: 'token-de-prueba',
        user: { id: 3, nombre: 'Admin', role: 'ADMINISTRADOR' },
      },
    });
    mockGet.mockResolvedValue({ data: [] });

    render(<App />);

    fireEvent.change(screen.getByLabelText('Correo institucional o usuario'), {
      target: { value: 'admin' },
    });
    fireEvent.change(screen.getByLabelText('Contraseña', { exact: true }), {
      target: { value: 'clave-de-prueba' },
    });
    fireEvent.click(screen.getByRole('button', { name: /Iniciar sesión/ }));

    expect(await screen.findByText('Panel de administración')).toBeInTheDocument();
    expect(JSON.parse(localStorage.getItem('usuario')).rol).toBe(ROLES.ADMINISTRADOR);
    expect(screen.getAllByRole('link', { name: 'Estudiantes' }).length).toBeGreaterThan(0);
    expect(screen.getByRole('link', { name: 'Gestionar estudiantes' })).toHaveAttribute('href', '/estudiantes');
    expect(screen.getAllByRole('link', { name: 'Usuarios' }).length).toBeGreaterThan(0);
    expect(screen.getAllByRole('link', { name: 'Ambientes' }).length).toBeGreaterThan(0);
    for (const nombre of ['Exámenes', 'Habilitaciones', 'Control de ingreso', 'Incidencias', 'Reportes']) {
      expect(screen.queryByRole('link', { name: nombre })).not.toBeInTheDocument();
    }
    await waitFor(() => expect(mockGet).toHaveBeenCalledWith('/usuarios'));
    expect(mockGet).not.toHaveBeenCalledWith('/me');
  });

  it('abre el directorio docente por materia y conserva el acceso a habilitaciones', async () => {
    localStorage.setItem('token', 'token-de-prueba');
    localStorage.setItem('usuario', JSON.stringify({ nombre: 'Docente', rol: ROLES.DOCENTE }));
    window.history.replaceState({}, '', '/estudiantes');
    mockGet.mockImplementation(async (path) => {
      if (path === '/me') return { data: { id: 8, nombre: 'Docente', rol: ROLES.DOCENTE } };
      if (path === '/docente/mis-materias') return { data: { materias: [{ id_asignatura: 12, asignatura: 'Álgebra' }] } };
      return { data: [] };
    });

    render(<App />);

    await waitFor(() => expect(screen.getByLabelText('Filtrar por materia')).toHaveValue('12'));
    expect(window.location.pathname).toBe('/estudiantes');
    await waitFor(() => expect(screen.getByRole('link', { name: 'Habilitaciones' })).toHaveAttribute('href', '/habilitaciones?id_asignatura=12'));
    expect(screen.getAllByRole('link', { name: 'Estudiantes' })[0]).toHaveAttribute('href', '/estudiantes?id_asignatura=12');
    await waitFor(() => expect(mockGet).toHaveBeenCalledWith('/estudiantes', { params: { page: 1, id_asignatura: '12' } }));
  });

  it('redirige al panel si un administrador abre directamente una ruta de exámenes', async () => {
    localStorage.setItem('token', 'token-de-prueba');
    localStorage.setItem(
      'usuario',
      JSON.stringify({ nombre: 'Admin', rol: ROLES.ADMINISTRADOR }),
    );
    window.history.replaceState({}, '', '/examenes');
    mockGet.mockResolvedValue({ data: [] });

    render(<App />);

    expect(await screen.findByText('Panel de administración')).toBeInTheDocument();
    expect(window.location.pathname).toBe('/');
    expect(mockGet).not.toHaveBeenCalledWith('/examenes');
  });

  it('no pierde el rol en caché si el perfil refrescado no incluye el campo', async () => {
    localStorage.setItem('token', 'token-de-prueba');
    localStorage.setItem(
      'usuario',
      JSON.stringify({ nombre: 'Ana', rol: ROLES.DOCENTE }),
    );
    mockGet.mockImplementation((path) =>
      path === '/me'
        ? Promise.resolve({ data: { data: { usuario: { nombre: 'Ana' } } } })
        : Promise.resolve({ data: [] }),
    );

    render(<App />);

    expect(await screen.findByText('Panel docente')).toBeInTheDocument();
    expect(JSON.parse(localStorage.getItem('usuario')).rol).toBe(ROLES.DOCENTE);
  });

  it('explica el problema cuando el usuario autenticado carece de rol reconocido', () => {
    localStorage.setItem('token', 'token-de-prueba');
    localStorage.setItem('usuario', JSON.stringify({ nombre: 'Ana' }));

    render(
      <MemoryRouter initialEntries={['/']}>
        <Routes>
          <Route
            element={<ProtectedRoute rolesPermitidos={[ROLES.ADMINISTRADOR]} />}
          >
            <Route path="/" element={<div>Panel privado</div>} />
          </Route>
        </Routes>
      </MemoryRouter>,
    );

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se pudo cargar el rol asociado a tu cuenta.',
    );
    expect(screen.queryByText('Panel privado')).not.toBeInTheDocument();
  });
});
