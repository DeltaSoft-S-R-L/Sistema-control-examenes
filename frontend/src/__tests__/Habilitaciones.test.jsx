import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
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
    mockGet.mockImplementation((path, config) => {
      if (path === '/examenes') {
        return Promise.resolve({ data: config?.params.id_asignatura === '4'
          ? [{ id_examen: 8, id_asignatura: 4, nombre: 'Parcial de otra materia' }]
          : [{ id_examen: 7, id_asignatura: 3, nombre: 'Parcial de prueba', fecha: '2026-12-15' }] });
      }
      if (path === '/docente/mis-materias') {
        return Promise.resolve({ data: { materias: [
          { id_asignatura: 3, codigo: 'MAT-03', asignatura: 'Materia tres' },
          { id_asignatura: 4, codigo: 'MAT-04', asignatura: 'Materia cuatro' },
        ] } });
      }
      if (path === '/estudiantes') {
        return Promise.resolve({
          data: {
            data: [{
              id_estudiante: 12,
              codigo_universitario: config?.params.id_asignatura === 4 ? 'SIS-MATERIA-4' : 'SIS-12',
              ci: '1234567',
              nombre: 'Ana',
              apellido: 'Prueba',
              correo: 'ana@example.test',
              estado: 'INACTIVO',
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

  it('consulta todos los estudiantes de una materia sin requerir examen', async () => {
    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);
    await screen.findByRole('option', { name: /MAT-03/ });
    fireEvent.change(screen.getByLabelText('Materia'), { target: { value: '3' } });

    expect(await screen.findByText('SIS-12')).toBeInTheDocument();
    expect(screen.getByText('INACTIVO')).toBeInTheDocument();
    expect(mockGet).toHaveBeenCalledWith('/estudiantes', { params: { page: 1, id_asignatura: 3 } });
    expect(mockGet.mock.calls.some(([ruta]) => ruta === '/habilitaciones')).toBe(false);
    expect(screen.queryByRole('columnheader', { name: 'Aula asignada' })).not.toBeInTheDocument();

    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });
    expect(screen.getByLabelText('Materia')).toHaveValue('3');
    expect(await screen.findByText('Aula 4')).toBeInTheDocument();
    expect(mockGet).toHaveBeenCalledWith('/estudiantes', { params: { page: 1, estado: 'ACTIVO', id_asignatura: 3 } });
  });

  it('carga exámenes y estudiantes de la misma materia al entrar por enlace y al cambiarla', async () => {
    render(<MemoryRouter initialEntries={['/habilitaciones?id_asignatura=3']}><Habilitaciones /></MemoryRouter>);
    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });
    expect(await screen.findByText('Aula 4')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Materia'), { target: { value: '4' } });
    expect(await screen.findByRole('option', { name: /Parcial de otra materia/ })).toBeInTheDocument();
    expect(await screen.findByText('SIS-MATERIA-4')).toBeInTheDocument();
    expect(screen.getByLabelText('Examen')).toHaveValue('');
    expect(screen.queryByRole('option', { name: /Parcial de prueba/ })).not.toBeInTheDocument();
    expect(screen.queryByText('SIS-12')).not.toBeInTheDocument();
    expect(mockGet).toHaveBeenCalledWith('/examenes', expect.objectContaining({ params: { per_page: 100, id_asignatura: '4' } }));
    expect(mockGet).toHaveBeenCalledWith('/estudiantes', { params: { page: 1, id_asignatura: 4 } });
  });

  it('muestra foto, aula y acciones en una sola tabla y filtra por estado', async () => {
    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);

    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });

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

  it('actualiza la asistencia al volver a la ventana y filtra por el estado visible', async () => {
    const respuestaBase = mockGet.getMockImplementation();
    let asistencia = 'AUSENTE';
    mockGet.mockImplementation(async (...args) => {
      const respuesta = await respuestaBase(...args);
      if (args[0] === '/habilitaciones') {
        const habilitacion = respuesta.data.data[0];
        habilitacion.estado_asistencia = asistencia;
        if (asistencia === 'EXPULSADO') habilitacion.estado = 'EXPULSADO';
      }
      return respuesta;
    });

    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);
    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });

    const fila = await screen.findByRole('row', { name: /SIS-12/ });
    expect(within(fila).getByText('Ausente')).toBeInTheDocument();

    asistencia = 'EN_SALA';
    fireEvent.focus(window);
    expect(await within(fila).findByText('En sala')).toBeInTheDocument();

    asistencia = 'EXPULSADO';
    fireEvent.focus(window);
    expect(await within(fila).findByText('Expulsado')).toBeInTheDocument();
    expect(within(fila).queryByRole('button', { name: 'Inhabilitar' })).not.toBeInTheDocument();

    const filtro = screen.getByLabelText('Filtrar por estado de habilitación');
    fireEvent.change(filtro, { target: { value: 'EXPULSADO' } });
    expect(screen.getByText('SIS-12')).toBeInTheDocument();
    fireEvent.change(filtro, { target: { value: 'PENDIENTE' } });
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

  it('alerta por fotografías ausentes o inválidas si el examen las requiere', async () => {
    mockGet.mockImplementation((path) => {
      if (path === '/examenes') {
        return Promise.resolve({ data: [{ id_examen: 7, id_asignatura: 3, nombre: 'Parcial de prueba', requiere_foto: true }] });
      }
      if (path === '/docente/mis-materias') {
        return Promise.resolve({ data: { materias: [{ id_asignatura: 3, codigo: 'MAT-03', asignatura: 'Materia tres' }] } });
      }
      if (path === '/estudiantes') {
        return Promise.resolve({ data: { data: [
          { id_estudiante: 12, codigo_universitario: 'SIS-12', nombre: 'Ana', apellido: 'Valida', foto: { estado_validacion: 'APROBADA' } },
          { id_estudiante: 13, codigo_universitario: 'SIS-13', nombre: 'Luis', apellido: 'SinFoto', foto: null },
          { id_estudiante: 14, codigo_universitario: 'SIS-14', nombre: 'Rosa', apellido: 'Invalida', foto: { estado_validacion: 'RECHAZADA' } },
        ], last_page: 1 } });
      }
      if (path === '/habilitaciones') return Promise.resolve({ data: { data: [], last_page: 1 } });
      return Promise.resolve({ data: [] });
    });

    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);
    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });

    expect(await screen.findByRole('alert')).toHaveTextContent('2 estudiantes visibles no tienen una fotografía aprobada.');
    expect(screen.getByText('Requerida: sin foto')).toBeInTheDocument();
    expect(screen.getByText('Requerida: no válida')).toBeInTheDocument();
  });

  it('no muestra la alerta por examen cuando el requisito está desactivado', async () => {
    mockGet.mockImplementation((path) => {
      if (path === '/examenes') {
        return Promise.resolve({ data: [{ id_examen: 7, id_asignatura: 3, nombre: 'Parcial de prueba', requiere_foto: false }] });
      }
      if (path === '/docente/mis-materias') return Promise.resolve({ data: { materias: [{ id_asignatura: 3, codigo: 'MAT-03', asignatura: 'Materia tres' }] } });
      if (path === '/estudiantes') {
        return Promise.resolve({ data: { data: [
          { id_estudiante: 13, codigo_universitario: 'SIS-13', nombre: 'Luis', apellido: 'SinFoto', foto: null },
        ], last_page: 1 } });
      }
      if (path === '/habilitaciones') return Promise.resolve({ data: { data: [], last_page: 1 } });
      return Promise.resolve({ data: [] });
    });

    render(<MemoryRouter><Habilitaciones /></MemoryRouter>);
    await screen.findByRole('option', { name: /Parcial de prueba/ });
    fireEvent.change(screen.getByLabelText('Examen'), { target: { value: '7' } });

    expect(await screen.findByText('Sin fotografía')).toBeInTheDocument();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });
});
