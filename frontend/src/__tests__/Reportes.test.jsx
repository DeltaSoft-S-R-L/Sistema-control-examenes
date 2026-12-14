import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import api from '../services/api';
import Reportes from '../pages/Reportes';

vi.mock('../services/api', () => ({ default: { get: vi.fn() } }));

describe('reportes generales', () => {
  beforeEach(() => vi.clearAllMocks());

  it('combina los filtros seleccionados y presenta la asistencia del examen', async () => {
    api.get.mockResolvedValueOnce({ data: [{ id_examen: 7, nombre: 'Parcial 1', fecha: '2026-11-20', asignatura: { nombre: 'Sistemas' } }] });
    api.get.mockResolvedValueOnce({ data: {
      categoria: 'asistencia',
      resumen: { total_registros: 1 },
      meta: { current_page: 1, last_page: 1, total: 1 },
      data: [{ id_habilitacion: 8, id_examen: 7, examen: 'Parcial 1', codigo_universitario: '20240001', apellido: 'Pérez', nombre: 'Ana', asistencia: 'PRESENTE', fecha_hora_ingreso: '2026-11-20 08:01', ambiente: 'Aula 1' }],
    } });

    const user = userEvent.setup();
    render(<MemoryRouter><Reportes /></MemoryRouter>);
    await user.selectOptions(await screen.findByLabelText('Examen'), '7');
    await user.click(screen.getByRole('button', { name: 'Generar reporte' }));

    await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/reportes/general', { params: { categoria: 'asistencia', per_page: 500, page: 1, id_examen: '7' } }));
    expect(await screen.findByText('20240001')).toBeInTheDocument();
    expect(screen.getByText('PRESENTE')).toBeInTheDocument();
    expect(screen.getByText('Aula 1')).toBeInTheDocument();
    expect(screen.getByText('1 registros encontrados')).toBeInTheDocument();
  });
});
