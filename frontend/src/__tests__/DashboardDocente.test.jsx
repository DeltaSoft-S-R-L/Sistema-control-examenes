import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import Dashboard from '../pages/Dashboard';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { get: vi.fn() } }));

beforeEach(() => {
  api.get.mockReset();
  localStorage.setItem('usuario', JSON.stringify({ id: 7, nombre: 'Ana', rol: 'DOCENTE' }));
});

afterEach(() => localStorage.clear());

it('consulta los totales por una sola materia y propaga la selección a sus accesos', async () => {
  let resolverCambio;
  const segundoExamen = new Promise((resolve) => { resolverCambio = resolve; });
  api.get.mockImplementation((ruta, config) => {
    if (ruta === '/docente/mis-materias') {
      return Promise.resolve({ data: { materias: [
        { id_asignatura: 10, nombre: 'Álgebra' },
        { id_asignatura: 20, nombre: 'Programación' },
      ] } });
    }
    if (ruta === '/examenes' && config.params.id_asignatura === '20') return segundoExamen;
    return Promise.resolve({ data: { total: ruta === '/estudiantes' ? 25 : 9, data: [{}] } });
  });

  render(<MemoryRouter><Dashboard /></MemoryRouter>);
  expect(await screen.findByRole('heading', { name: '9' })).toBeInTheDocument();
  expect(screen.getByRole('heading', { name: '25' })).toBeInTheDocument();
  const selector = screen.getByLabelText('Materia asignada');
  expect(selector).toHaveValue('10');

  fireEvent.change(selector, { target: { value: '20' } });
  expect(screen.queryByRole('heading', { name: '9' })).not.toBeInTheDocument();
  expect(screen.getAllByRole('status', { name: 'Cargando total' })).toHaveLength(2);
  for (const ruta of ['examenes', 'estudiantes', 'habilitaciones', 'reportes']) {
    expect(screen.getAllByRole('link').some((link) => link.getAttribute('href') === `/${ruta}?id_asignatura=20`)).toBe(true);
  }
  resolverCambio({ data: { total: 3 } });
  expect(await screen.findByRole('heading', { name: '3' })).toBeInTheDocument();
  expect(api.get.mock.calls.filter(([ruta]) => ruta !== '/docente/mis-materias')
    .map(([, config]) => config.params.id_asignatura)).toEqual(['10', '10', '20', '20']);
});

it('muestra totales en cero y no consulta listados si el docente no tiene materias', async () => {
  api.get.mockResolvedValue({ data: { materias: [] } });
  render(<MemoryRouter><Dashboard /></MemoryRouter>);

  expect(await screen.findByText('No tienes materias asignadas actualmente')).toBeInTheDocument();
  await waitFor(() => expect(screen.getAllByRole('heading', { name: '0' })).toHaveLength(2));
  expect(api.get).toHaveBeenCalledTimes(1);
});
