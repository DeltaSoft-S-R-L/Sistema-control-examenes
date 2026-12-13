import React from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { mockGet, mockPut } = vi.hoisted(() => ({
  mockGet: vi.fn(),
  mockPut: vi.fn(),
}));

vi.mock('../services/api', () => ({
  default: {
    get: mockGet,
    put: mockPut,
  },
}));

import AsignarMateriasModal from '../components/usuarios/AsignarMateriasModal';

describe('buscador de materias para docentes', () => {
  beforeEach(() => {
    mockGet.mockReset();
    mockPut.mockReset().mockResolvedValue({ data: {} });
    mockGet.mockImplementation((path, config) => {
      if (path === '/facultades') {
        return Promise.resolve({ data: [
          { id_facultad: 10, nombre: 'Tecnología' },
          { id_facultad: 20, nombre: 'Ciencias Jurídicas' },
        ] });
      }
      if (path === '/carreras') {
        return Promise.resolve({ data: [
          { id_carrera: 1, id_facultad: 10, nombre: 'Ingeniería' },
          { id_carrera: 2, id_facultad: 20, nombre: 'Derecho' },
        ] });
      }
      if (path === '/usuarios/9/materias') {
        return Promise.resolve({ data: { materias: [] } });
      }
      if (path === '/asignaturas' && String(config?.params?.id_carrera) === '1') {
        return Promise.resolve({ data: [
          { id_asignatura: 31, codigo: 'MAT-101', nombre: 'Cálculo diferencial' },
          { id_asignatura: 32, codigo: 'PHY-202', nombre: 'Física I' },
        ] });
      }
      if (path === '/asignaturas' && String(config?.params?.id_carrera) === '2') {
        return Promise.resolve({ data: [
          { id_asignatura: 33, codigo: 'DER-303', nombre: 'Derecho civil' },
        ] });
      }
      return Promise.resolve({ data: [] });
    });
  });

  afterEach(() => cleanup());

  it('busca por nombre o código en vivo y conserva las selecciones al filtrar', async () => {
    render(<AsignarMateriasModal mostrar docente={{ id_usuario: 9, nombre: 'Ana', apellido: 'Docente' }} onCerrar={vi.fn()} />);

    const carrera = await screen.findByLabelText('Carrera');
    await waitFor(() => expect(carrera).not.toBeDisabled());
    fireEvent.change(carrera, { target: { value: '1' } });
    const buscar = await screen.findByLabelText('Buscar materias');

    fireEvent.change(buscar, { target: { value: 'calculo' } });
    expect(await screen.findByText('MAT-101 - Cálculo diferencial')).toBeInTheDocument();
    expect(screen.queryByText('PHY-202 - Física I')).not.toBeInTheDocument();
    fireEvent.click(screen.getByLabelText(/MAT-101 - Cálculo diferencial/));

    fireEvent.change(buscar, { target: { value: 'PHY-202' } });
    expect(await screen.findByText('PHY-202 - Física I')).toBeInTheDocument();
    expect(screen.queryByText('MAT-101 - Cálculo diferencial')).not.toBeInTheDocument();
    fireEvent.click(screen.getByLabelText(/PHY-202 - Física I/));

    fireEvent.change(buscar, { target: { value: 'sin coincidencias' } });
    expect(await screen.findByText('No hay materias que coincidan con la búsqueda.')).toBeInTheDocument();
    fireEvent.change(buscar, { target: { value: '' } });

    expect(await screen.findByLabelText(/MAT-101 - Cálculo diferencial/)).toBeChecked();
    expect(screen.getByLabelText(/PHY-202 - Física I/)).toBeChecked();
    fireEvent.click(screen.getByRole('button', { name: 'Guardar asignaciones' }));

    await waitFor(() => expect(mockPut).toHaveBeenCalledWith(
      '/usuarios/9/materias',
      { materias: [
        { id_carrera: 1, id_asignatura: 31 },
        { id_carrera: 1, id_asignatura: 32 },
      ] },
    ));
  });

  it('filtra por facultad y carrera sin perder las asignaciones elegidas', async () => {
    render(<AsignarMateriasModal mostrar docente={{ id_usuario: 9, nombre: 'Ana', apellido: 'Docente' }} onCerrar={vi.fn()} />);

    const carrera = await screen.findByLabelText('Carrera');
    await waitFor(() => expect(carrera).not.toBeDisabled());
    const facultad = screen.getByLabelText('Facultad');
    fireEvent.change(facultad, { target: { value: '10' } });
    expect(screen.queryByRole('option', { name: 'Derecho' })).not.toBeInTheDocument();
    fireEvent.change(carrera, { target: { value: '1' } });
    fireEvent.click(await screen.findByLabelText('MAT-101 - Cálculo diferencial'));

    fireEvent.change(facultad, { target: { value: '20' } });
    expect(carrera).toHaveValue('');
    expect(screen.queryByRole('option', { name: 'Ingeniería' })).not.toBeInTheDocument();
    fireEvent.change(carrera, { target: { value: '2' } });
    fireEvent.click(await screen.findByLabelText('DER-303 - Derecho civil'));
    expect(screen.queryByText('MAT-101 - Cálculo diferencial')).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Guardar asignaciones' }));
    await waitFor(() => expect(mockPut).toHaveBeenCalledWith('/usuarios/9/materias', {
      materias: [
        { id_carrera: 1, id_asignatura: 31 },
        { id_carrera: 2, id_asignatura: 33 },
      ],
    }));
  });
});
