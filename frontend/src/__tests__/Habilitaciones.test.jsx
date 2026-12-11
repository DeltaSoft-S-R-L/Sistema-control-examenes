import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

const { mockGet, mockPatch } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPatch: vi.fn(),
}));

vi.mock('../services/api', () => ({
  default: {
    get: mockGet,
    patch: mockPatch,
    post: vi.fn(),
  },
}));

import Habilitaciones from '../pages/Habilitaciones';

describe('vista unificada de estudiantes docentes', () => {
  beforeEach(() => {
    localStorage.clear();
    localStorage.setItem('usuario', JSON.stringify({ rol: 'DOCENTE' }));
    mockGet.mockReset();
    mockPatch.mockReset();
    mockGet.mockImplementation((path) => {
      if (path === '/examenes') {
        return Promise.resolve({ data: [{ id_examen: 7, id_asignatura: 3, nombre: 'Parcial de prueba', fecha: '2026-12-15' }] });
      }
      if (path === '/docente/mis-materias') {
        return Promise.resolve({ data: { materias: [{ id_asignatura: 3, codigo: 'MAT-03', asignatura: 'Materia tres' }] } });
      }
      if (path === '/estudiantes') {
        return Promise.resolve({
          data: {
            data: [{
              id_estudiante: 12,
              codigo_universitario: 'SIS-12',
              ci: '1234567',
              nombre: 'Ana',
              apellido: 'Prueba',
              correo: 'ana@example.test',
              foto: { estado_validacion: 'APROBADA' },
            }],
            last_page: 1,
          },
        });
      }
      if (path === '/habilitaciones') {
        return Promise.resolve({
          data: {
            data: [{
              id_habilitacion: 44,
              id_estudiante: 12,
              id_examen: 7,
              estado: 'HABILITADO',
              estudiante: { id_estudiante: 12, nombre: 'Ana', apellido: 'Prueba' },
              asignacion_ambiente: { ambiente: { nombre: 'Aula 4' } },
            }],
            last_page: 1,
          },
        });
      }
      return Promise.resolve({ data: [] });
    });
  });

  afterEach(() => cleanup());

  it('muestra foto, aula y acciones en una sola tabla y filtra por estado', async () => {
    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);

    fireEvent.change(await screen.findByLabelText('Examen'), { target: { value: '7' } });

    expect(await screen.findByText('Aula 4')).toBeInTheDocument();
    expect(screen.getByText('Válida')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Inhabilitar' })).toBeInTheDocument();
    expect(screen.queryByText('Habilitaciones vigentes')).not.toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Filtrar por estado de habilitación'), {
      target: { value: 'PENDIENTE' },
    });
    expect(await screen.findByText('No se encontraron estudiantes con este estado.')).toBeInTheDocument();
    expect(screen.queryByText('SIS-12')).not.toBeInTheDocument();
  });

  it('integra el importador CSV y ofrece las materias asignadas', async () => {
    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);
    const botonImportar = await screen.findByRole('button', { name: 'Importar CSV' });
    await waitFor(() => expect(botonImportar).not.toBeDisabled());
    fireEvent.click(botonImportar);

    const materia = await screen.findByLabelText(/Materia de destino/);
    expect(materia).toHaveTextContent('MAT-03 · Materia tres');
  });
});
