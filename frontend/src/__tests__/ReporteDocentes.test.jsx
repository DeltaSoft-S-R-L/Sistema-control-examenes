import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

const { mockGet } = vi.hoisted(() => ({ mockGet: vi.fn() }));

vi.mock('../services/api', () => ({ default: { get: mockGet } }));

import ReporteDocentes from '../pages/ReporteDocentes';

describe('ReporteDocentes', () => {
  beforeEach(() => {
    mockGet.mockReset();
    mockGet.mockImplementation((url) => {
      if (url === '/facultades') return Promise.resolve({ data: [{ id_facultad: 1, nombre: 'Facultad de Ciencias' }] });
      if (url === '/carreras') return Promise.resolve({ data: [{ id_carrera: 2, nombre: 'Biología' }] });
      if (url === '/asignaturas') return Promise.resolve({ data: [{ id_asignatura: 3, codigo: 'BIO-101', nombre: 'Biología celular' }] });
      if (url === '/reportes/docentes') return Promise.resolve({ data: {
        data: [{
          id_usuario: 7,
          nombre_completo: 'Ana Pérez',
          carrera: 'Biología',
          asignaturas: ['BIO-101 - Biología celular'],
          correo: 'ana@example.test',
          estado: 'ACTIVO',
        }],
        resumen: { total_registros: 1 },
      } });
      return Promise.reject(new Error(`Endpoint inesperado: ${url}`));
    });
  });

  afterEach(() => vi.restoreAllMocks());

  it('envía los filtros seleccionados y presenta todas las columnas del reporte', async () => {
    render(<MemoryRouter><ReporteDocentes /></MemoryRouter>);

    fireEvent.change(await screen.findByLabelText('Facultad'), { target: { value: '1' } });
    fireEvent.change(await screen.findByLabelText('Carrera'), { target: { value: '2' } });
    fireEvent.change(await screen.findByLabelText('Asignatura'), { target: { value: '3' } });
    fireEvent.change(screen.getByLabelText('Nombre o apellido'), { target: { value: 'Pérez' } });
    fireEvent.click(screen.getByRole('button', { name: 'Generar reporte' }));

    await waitFor(() => expect(mockGet).toHaveBeenCalledWith('/reportes/docentes', {
      params: { id_facultad: '1', id_carrera: '2', id_asignatura: '3', buscar: 'Pérez' },
    }));
    expect(await screen.findByText('Ana Pérez')).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'Biología' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'BIO-101 - Biología celular' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'ana@example.test' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'ACTIVO' })).toBeInTheDocument();
  });

  it('ofrece descarga CSV e impresión para guardar como PDF', async () => {
    const createObjectURL = vi.fn(() => 'blob:reporte');
    const revokeObjectURL = vi.fn();
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: createObjectURL });
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: revokeObjectURL });
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    const imprimir = vi.spyOn(window, 'print').mockImplementation(() => {});
    render(<MemoryRouter><ReporteDocentes /></MemoryRouter>);
    fireEvent.click(await screen.findByRole('button', { name: 'Generar reporte' }));

    fireEvent.click(await screen.findByRole('button', { name: 'Descargar CSV' }));
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir / PDF' }));

    expect(createObjectURL).toHaveBeenCalledOnce();
    expect(click).toHaveBeenCalledOnce();
    expect(imprimir).toHaveBeenCalledOnce();
  });
});
