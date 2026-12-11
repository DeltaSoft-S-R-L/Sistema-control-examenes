import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import ImportarEstudiantesModal from '../components/estudiantes/ImportarEstudiantesModal';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { post: vi.fn() } }));

describe('ImportarEstudiantesModal', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('verifica el CSV sin importar y luego confirma la materia seleccionada', async () => {
    const user = userEvent.setup();
    const onImportado = vi.fn();
    api.post
      .mockResolvedValueOnce({ data: {
        message: 'Verificación completada. No se guardaron cambios.',
        materia_destino: { id_asignatura: 8, codigo: 'MAT-08', nombre: 'Álgebra' },
        resumen: { filas: 1, nuevos: 1, existentes: 0, duplicados: 0, con_errores: 0, importables: 1 },
        data: [{ fila: 2, estado: 'NUEVO', ci: '12345678', codigo_universitario: '202600008', nombre: 'Ana', apellido: 'Rojas', asignaturas: 'MAT-08', errores: [] }],
      } })
      .mockResolvedValueOnce({ data: { message: 'Proceso de importación finalizado.', importados: 1, errores: [] } });

    render(
      <ImportarEstudiantesModal
        mostrar
        onCerrar={vi.fn()}
        onImportado={onImportado}
        esDocente
        materias={[{ id_asignatura: 8, codigo: 'MAT-08', asignatura: 'Álgebra' }]}
      />,
    );

    await user.selectOptions(screen.getByLabelText(/Materia de destino/), '8');
    const archivo = new File([
      'ci,codigo_universitario,nombre,apellido,correo,estado,carrera,asignaturas\n12345678,202600008,Ana,Rojas,ana@example.test,ACTIVO,INF,MAT-08',
    ], 'estudiantes.csv', { type: 'text/csv' });
    await user.upload(screen.getByLabelText(/Archivo CSV/), archivo);

    const confirmar = screen.getByRole('button', { name: /Confirmar importación/ });
    expect(confirmar).toBeDisabled();
    await user.click(screen.getByRole('button', { name: /Verificar información/ }));

    expect(await screen.findByText(/Verificación completada/)).toBeInTheDocument();
    expect(screen.getByText('NUEVO')).toBeInTheDocument();
    expect(screen.getByText(/Total: 1 · Nuevos: 1 · Existentes en el sistema: 0/)).toBeInTheDocument();
    expect(screen.getByText(/Válidos para importar: 1/)).toBeInTheDocument();
    expect(api.post).toHaveBeenNthCalledWith(1, '/estudiantes/importar/verificar', expect.any(FormData), expect.any(Object));
    const formularioVerificado = api.post.mock.calls[0][1];
    expect(formularioVerificado.get('id_asignatura')).toBe('8');
    expect(formularioVerificado.get('archivo').name).toBe('estudiantes.csv');
    expect(confirmar).toBeEnabled();

    await user.click(confirmar);

    await waitFor(() => expect(api.post).toHaveBeenNthCalledWith(2, '/estudiantes/importar', expect.any(FormData), expect.any(Object)));
    expect(onImportado).toHaveBeenCalledWith(expect.objectContaining({ importados: 1 }));
  });
});
