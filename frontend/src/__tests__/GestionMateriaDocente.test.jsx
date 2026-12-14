import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, useLocation } from 'react-router-dom';
import Examenes from '../pages/Examenes';
import Estudiantes from '../pages/Estudiantes';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const materias = [
  { id_asignatura: 10, nombre: 'Álgebra', asignatura: 'Álgebra', codigo: 'MAT10' },
  { id_asignatura: 20, nombre: 'Programación', asignatura: 'Programación', codigo: 'INF20' },
];

function RutaActual() {
  return <output aria-label="URL actual">{useLocation().search}</output>;
}

beforeEach(() => {
  localStorage.setItem('usuario', JSON.stringify({ id: 7, nombre: 'Ana', rol: 'DOCENTE' }));
  api.get.mockReset();
  api.get.mockImplementation(async (ruta) => {
    if (ruta === '/docente/mis-materias') return { data: { materias } };
    if (ruta === '/asignaturas') return { data: materias };
    return { data: { data: [] } };
  });
});

afterEach(() => localStorage.clear());

it('corrige una URL ajena y cambia de materia con los filtros actuales y el modal preseleccionado', async () => {
  render(<MemoryRouter initialEntries={['/examenes?id_asignatura=999']}><Examenes /><RutaActual /></MemoryRouter>);
  const selector = screen.getByLabelText('Filtrar por materia');
  await waitFor(() => expect(selector).toHaveValue('10'));
  await waitFor(() => expect(screen.getByLabelText('URL actual')).toHaveTextContent('?id_asignatura=10'));
  expect(screen.queryByRole('option', { name: 'Todas mis materias' })).not.toBeInTheDocument();

  fireEvent.change(screen.getByPlaceholderText(/Parcial de Software/i), { target: { value: 'Parcial' } });
  fireEvent.change(selector, { target: { value: '20' } });
  await waitFor(() => expect(api.get).toHaveBeenCalledWith('/examenes', {
    params: { id_asignatura: '20', buscar: 'Parcial', page: 1 },
  }));
  await waitFor(() => expect(screen.getByLabelText('URL actual')).toHaveTextContent('?id_asignatura=20'));
  expect(api.get.mock.calls.filter(([ruta]) => ruta === '/examenes')
    .map(([, config]) => config.params.id_asignatura)).toEqual(['10', '20']);

  fireEvent.click(screen.getByRole('button', { name: 'Nuevo Examen' }));
  await waitFor(() => expect(screen.getByLabelText(/Asignatura \*/i)).toHaveValue('20'));
});

it('abre Estudiantes con la materia asignada del enlace y evita consultas globales', async () => {
  render(<MemoryRouter initialEntries={['/estudiantes?id_asignatura=20']}><Estudiantes /></MemoryRouter>);
  await waitFor(() => expect(screen.getByLabelText('Filtrar por materia')).toHaveValue('20'));
  expect(screen.queryByRole('option', { name: 'Todas mis materias' })).not.toBeInTheDocument();
  expect(api.get.mock.calls.filter(([ruta]) => ruta === '/estudiantes')
    .map(([, config]) => config.params.id_asignatura)).toEqual(['20']);
});

it('bloquea el selector y la creación si el docente no tiene materias asignadas', async () => {
  api.get.mockResolvedValue({ data: { materias: [] } });
  render(<MemoryRouter><Examenes /></MemoryRouter>);
  expect(await screen.findByText('No tienes materias asignadas')).toBeInTheDocument();
  expect(screen.getByLabelText('Filtrar por materia')).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Nuevo Examen' })).toBeDisabled();
  expect(api.get.mock.calls.map(([ruta]) => ruta)).toEqual(['/docente/mis-materias']);
});
