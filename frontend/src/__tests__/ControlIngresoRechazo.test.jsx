import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import ControlIngreso from '../pages/ControlIngreso';
import StudentCard from '../components/estudiantes/StudentCard';
import api from '../services/api';

// jsdom no implementa todavía la apertura y el cierre de <dialog>.
HTMLDialogElement.prototype.showModal ??= function () { this.setAttribute('open', ''); };
HTMLDialogElement.prototype.close ??= function () { this.removeAttribute('open'); };


// Mock de la API de axios
vi.mock('../services/api', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
  },
}));

describe('Pruebas de interfaz de usuario - Respuesta de Examen No Correspondiente', () => {
  const listaExamenesMock = [
    {
      id_examen: 101,
      nombre: 'Primer Parcial - Ingeniería de Software',
      fecha: '2026-11-20',
      hora_inicio: '08:00',
    },
  ];

  beforeEach(() => {
    vi.clearAllMocks();
    api.post.mockReset();
    window.HTMLMediaElement.prototype.play = vi.fn().mockResolvedValue(undefined);
    api.get.mockImplementation((url) => url === '/examenes'
      ? Promise.resolve({ data: listaExamenesMock })
      : Promise.resolve({ data: { estado: 'NO_ASOCIADO', motivo: 'El estudiante no está asociado a este examen.' } }));
  });

  it('debe rechazar estudiante de examen no correspondiente, omitir botón de autorizar y mostrar advertencia', async () => {
    const user = userEvent.setup();

    // 1. Mockear la respuesta del backend para un estudiante NO asociado al examen
    api.post.mockResolvedValueOnce({
      data: {
        identificado: true,
        estudiante: {
          id: 55,
          nombres: 'Carlos',
          apellidos: 'Fernandez',
          ci: '8877665',
          codigo_sis: '202099999',
        },
        examen: { id: 101, asignatura: 'Ingeniería de Software' },
        habilitacion: {
  estado: 'NO_ASOCIADO',
  habilitado: false,
  motivo: 'El estudiante no está asociado a este examen.',
},
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);

    // Esperar a que se carguen los exámenes
    await waitFor(() => {
      expect(screen.getByText(/Primer Parcial - Ingeniería de Software/i)).toBeInTheDocument();
    });

    // 2. Ingresar C.I. y verificar
    const inputCI = screen.getByPlaceholderText(/Ej. 1234567/i);
    await user.type(inputCI, '8877665');

    const btnVerificar = screen.getByRole('button', { name: /Verificar Estudiante/i });
    await user.click(btnVerificar);

    // 3. Validar presencia del mensaje de advertencia
    await waitFor(() => {
      expect(screen.getByText(/Estudiante No Asociado/i)).toBeInTheDocument();
    });
    expect(screen.getByText(/ACCESO DENEGADO/i)).toBeInTheDocument();
    expect(screen.getByText(/Carlos Fernandez/i)).toBeInTheDocument();

    // 4. Verificar que el botón/indicador de autorizar permanezca ausente
    expect(screen.queryByText(/ACCESO AUTORIZADO/i)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Autorizar/i })).not.toBeInTheDocument();

    // 5. Criterio de aceptación: El estado de la interfaz se limpia adecuadamente tras el rechazo
    const btnSiguiente = screen.getByRole('button', { name: /Siguiente estudiante/i });
    expect(btnSiguiente).toBeInTheDocument();
    await user.click(btnSiguiente);

    // La tarjeta de rechazo desaparece y el formulario vuelve al estado inicial limpio
    await waitFor(() => {
      expect(screen.queryByText(/Estudiante No Asociado/i)).not.toBeInTheDocument();
      expect(screen.queryByText(/ACCESO DENEGADO/i)).not.toBeInTheDocument();
    });

    const inputLimpio = screen.getByPlaceholderText(/Ej. 1234567/i);
    expect(inputLimpio).toBeInTheDocument();
    expect(inputLimpio.value).toBe('');
  });

  it.each(['rechazar', 'confirmar'])('permite %s un rechazo con una posible suplantación', async (decision) => {
    const user = userEvent.setup();
    api.post.mockRejectedValueOnce({ response: { status: 422, data: {
      code: 'NO_ASOCIADO',
      message: 'El estudiante no pertenece a este examen.',
      estudiante: { id: 55, nombre: 'Carlos', apellido: 'Fernández' },
      confirmacion_suplantacion: 'comprobante-de-prueba',
    } } });
    if (decision === 'confirmar') api.post.mockResolvedValueOnce({ data: { message: 'Suplantación registrada.' } });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    await screen.findByRole('option', { name: /Primer Parcial/ });
    await user.type(screen.getByPlaceholderText(/Ej. 1234567/i), '8877665');
    await user.click(screen.getByRole('button', { name: /Verificar Estudiante/i }));

    const botonRechazo = await screen.findByRole('button', { name: 'Rechazar sin registrar' });
    expect(screen.queryByRole('button', { name: /Autorizar e Ingresar/i })).not.toBeInTheDocument();
    if (decision === 'rechazar') {
      await user.click(botonRechazo);
      expect(api.post).toHaveBeenCalledTimes(1);
      expect(screen.queryByText('Carlos Fernández')).not.toBeInTheDocument();
      return;
    }

    await user.click(screen.getByRole('button', { name: /Registrar suplantación/ }));
    expect(api.post).toHaveBeenCalledTimes(1);
    const confirmar = screen.getByRole('button', { name: 'Confirmar suplantación' });
    expect(confirmar).toBeDisabled();
    await user.type(screen.getByLabelText('Describe qué evidencia verificaste'), 'La identidad cotejada no coincide.');
    await user.click(confirmar);

    expect(api.post).toHaveBeenLastCalledWith('/verificaciones/suplantacion', {
      confirmacion: 'comprobante-de-prueba',
      descripcion: 'La identidad cotejada no coincide.',
    });
    expect(await screen.findByText('Suplantación registrada en el historial disciplinario.')).toBeInTheDocument();
  });

  it('debe mostrar mensaje de alerta cuando el backend responde con error HTTP (ej. 404 o 422)', async () => {
    const user = userEvent.setup();

    // Mockear respuesta errónea del backend
    api.post.mockRejectedValueOnce({
      response: {
        status: 404,
        data: {
          message: 'Estudiante no registrado en esta sesión de examen.',
        },
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);

    await waitFor(() => {
      expect(screen.getByText(/Primer Parcial - Ingeniería de Software/i)).toBeInTheDocument();
    });

    const inputCI = screen.getByPlaceholderText(/Ej. 1234567/i);
    await user.type(inputCI, '9999999');

    const btnVerificar = screen.getByRole('button', { name: /Verificar Estudiante/i });
    await user.click(btnVerificar);

    // Criterio de aceptación: La prueba valida la presencia del mensaje de advertencia
    await waitFor(() => {
      expect(
        screen.getByText(/Estudiante no registrado en esta sesión de examen./i)
      ).toBeInTheDocument();
    });

    // Verificar que nunca se autorice el acceso
    expect(screen.queryByText(/ACCESO AUTORIZADO/i)).not.toBeInTheDocument();
  });

  it('avisa que el examen no tiene habilitados sin culpar al estudiante', async () => {
    const mensaje = 'Este examen aún no cuenta con estudiantes habilitados.';
    api.post.mockRejectedValueOnce({
      response: {
        status: 422,
        data: { code: 'NO_ASOCIADO', motivo_rechazo: 'EXAMEN_SIN_HABILITADOS', message: mensaje },
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    const verificar = screen.getByRole('button', { name: /Verificar Estudiante/i });
    await waitFor(() => expect(verificar).toBeEnabled());
    fireEvent.change(screen.getByPlaceholderText(/Ej. 1234567/i), { target: { value: '99887766' } });
    fireEvent.click(verificar);

    expect(await screen.findByRole('alert')).toHaveTextContent(mensaje);
    expect(screen.queryByText(/Estudiante No Asociado/i)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Autorizar ingreso/i })).not.toBeInTheDocument();
  });

  it('conserva el mensaje de foto requerida si cambia al confirmar el ingreso', async () => {
    const mensaje = 'El estudiante debe tener una fotografía válida y aprobada para ingresar al examen.';
    api.get.mockImplementation(async (url) => ({
      data: url === '/examenes' ? [{
        ...listaExamenesMock[0],
        asignaciones_ambiente: [{ id_asignacion_ambiente: 12, ambiente: { nombre: 'Aula 12' } }],
      }] : [],
    }));
    api.post
      .mockResolvedValueOnce({ data: {
        estudiante: { id: 55, nombres: 'Carlos', apellidos: 'Fernández' },
        examen: { id: 101 },
        habilitacion: { id_habilitacion: 75, estado: 'HABILITADO', habilitado: true },
      } })
      .mockRejectedValueOnce({ response: { status: 409, data: { code: 'FOTO_OBLIGATORIA', message: mensaje } } });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    const verificar = screen.getByRole('button', { name: /Verificar Estudiante/i });
    await waitFor(() => expect(verificar).toBeEnabled());
    fireEvent.change(screen.getByPlaceholderText(/Ej. 1234567/i), { target: { value: '99887766' } });
    fireEvent.click(verificar);
    fireEvent.click(await screen.findByRole('button', { name: /Autorizar e Ingresar/i }));

    expect(await screen.findByRole('alert')).toHaveTextContent(mensaje);
    expect(screen.queryByText(/Doble ingreso detectado/i)).not.toBeInTheDocument();
  });

  it('debe mostrar tarjeta de rechazo cuando NO_ASOCIADO llega sin datos del estudiante', async () => {
    const user = userEvent.setup();
    api.post.mockRejectedValueOnce({
      response: {
        status: 422,
        data: { code: 'NO_ASOCIADO', message: 'El estudiante no pertenece a este examen.' },
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    await screen.findByText(/Primer Parcial - Ingeniería de Software/i);
    await user.type(screen.getByPlaceholderText(/Ej. 1234567/i), '99887766');
    await user.click(screen.getByRole('button', { name: /Verificar Estudiante/i }));

    expect((await screen.findAllByText(/Estudiante No Asociado/i)).length).toBeGreaterThan(0);
    expect(screen.getByText(/Identificador consultado: 99887766/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Confirmar ingreso/i })).not.toBeInTheDocument();
  });

  it.each([
    ['NO_ASOCIADO', 'foto_url'],
    ['EXAMEN_NO_CORRESPONDIENTE', 'url_foto'],
  ])('conserva la foto y bloquea la confirmación cuando la API responde 422 %s', async (code, campoFoto) => {
    const user = userEvent.setup();
    const urlFoto = '/api/estudiante/foto/55/archivo?signature=firma-de-prueba';
    api.post.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          code,
          message: 'El estudiante no pertenece a este examen.',
          estudiante: { id: 55, nombres: 'Carlos', apellidos: 'Fernandez', [campoFoto]: urlFoto },
        },
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    await screen.findByText(/Primer Parcial - Ingeniería de Software/i);
    await user.type(screen.getByPlaceholderText(/Ej. 1234567/i), '8877665');
    await user.click(screen.getByRole('button', { name: /Verificar Estudiante/i }));

    expect(await screen.findByRole('img', { name: 'Fotografía de Carlos Fernandez' })).toHaveAttribute('src', urlFoto);
    expect(screen.getByText(/ACCESO DENEGADO/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Autorizar|Confirmar ingreso/i })).not.toBeInTheDocument();
    expect(api.post).toHaveBeenCalledTimes(1);

    await user.click(screen.getByRole('button', { name: 'Ampliar foto de Carlos Fernandez' }));
    fireEvent.error(screen.getByRole('img', { name: 'Fotografía ampliada de Carlos Fernandez' }));
    expect(screen.getByRole('img', { name: 'Fotografía no disponible' })).toBeInTheDocument();
    expect(screen.queryByRole('img', { name: 'Sin fotografía registrada' })).not.toBeInTheDocument();
  });

  describe('Componente StudentCard - Validación unitaria del estado NO_ASOCIADO', () => {
    it('muestra acceso denegado y no ofrece opción de autorizar', () => {
      const mockOnSiguiente = vi.fn();
      const mockOnVerMotivo = vi.fn();

      render(
        <StudentCard
          estudiante={{
            nombre: 'Ana',
            apellido: 'Gomez',
            ci: '1234567',
            codigo_universitario: '202011111',
            carrera: 'Ing. Sistemas',
          }}
          habilitacion={{
            estado: 'NO_ASOCIADO',
            habilitado: false,
            motivo: 'Materia o examen no asignado',
          }}
          onSiguiente={mockOnSiguiente}
          onVerMotivo={mockOnVerMotivo}
        />
      );

      // Botón autorizar ausente
      expect(screen.queryByText(/ACCESO AUTORIZADO/i)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: /Autorizar/i })).not.toBeInTheDocument();

      // Advertencia y denegación presentes
      expect(screen.getByText(/Estudiante No Asociado/i)).toBeInTheDocument();
      expect(screen.getByText(/ACCESO DENEGADO/i)).toBeInTheDocument();
      expect(screen.getByRole('button', { name: /Ver motivo/i })).toBeInTheDocument();
    });

    it('muestra tarjeta ámbar con mensaje DEBE DIRIGIRSE AL AULA cuando el estado es AULA_INCORRECTA', () => {
      const mockOnSiguiente = vi.fn();

      render(
        <StudentCard
          estudiante={{
            nombre: 'Elena',
            apellido: 'Rojas',
            ci: '7766554',
            codigo_universitario: '20210001',
          }}
          habilitacion={{
            estado: 'AULA_INCORRECTA',
            ambiente_asignado: {
              nombre: 'Aula 691B',
              ubicacion: 'Edificio Nuevo - Piso 2',
            },
          }}
          onSiguiente={mockOnSiguiente}
        />
      );

      // Botón autorizar ausente
      expect(screen.queryByText(/ACCESO AUTORIZADO/i)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: /Autorizar/i })).not.toBeInTheDocument();

      // Tarjeta ámbar y advertencia de redirección presentes
      expect(screen.getByText(/DEBE DIRIGIRSE AL AULA:/i)).toBeInTheDocument();
      expect(screen.getByText(/Aula 691B/i)).toBeInTheDocument();
      expect(screen.getByText(/Edificio Nuevo - Piso 2/i)).toBeInTheDocument();
      expect(screen.getByRole('button', { name: /Siguiente estudiante/i })).toBeInTheDocument();
    });
  });

  it('debe desplegar la tarjeta ámbar al recibir HTTP 422 con AULA_INCORRECTA y aula asignada', async () => {
    const user = userEvent.setup();

    // Mockear la respuesta HTTP 422 del backend para discrepancia de aula (ING-04)
    api.post.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          code: 'AULA_INCORRECTA',
          message: 'El estudiante está asignado a otra aula.',
          ambiente_asignado: {
            nombre: 'Aula 691B',
            ubicacion: 'Edificio Nuevo - Piso 2',
          },
          estudiante: {
            id_estudiante: 33,
            nombre: 'Rodrigo',
            apellido: 'Torrez',
            ci: '5544332',
            codigo_universitario: '20210099',
          },
        },
      },
    });

    render(<ControlIngreso metodoInicial="ci_sis" />);

    await waitFor(() => {
      expect(screen.getByText(/Primer Parcial - Ingeniería de Software/i)).toBeInTheDocument();
    });

    const inputCI = screen.getByPlaceholderText(/Ej. 1234567/i);
    await user.type(inputCI, '5544332');

    const btnVerificar = screen.getByRole('button', { name: /Verificar Estudiante/i });
    await user.click(btnVerificar);

    // Debe mostrar la tarjeta ámbar con el mensaje "DEBE DIRIGIRSE AL AULA: Aula 691B"
    await waitFor(() => {
      expect(screen.getByText(/DEBE DIRIGIRSE AL AULA:/i)).toBeInTheDocument();
    });
    expect(screen.getByText(/Aula 691B/i)).toBeInTheDocument();
    expect(screen.getByText(/Edificio Nuevo - Piso 2/i)).toBeInTheDocument();

    // Botón de autorizar debe permanecer ausente
    expect(screen.queryByRole('button', { name: /Autorizar/i })).not.toBeInTheDocument();
    expect(screen.queryByText(/ACCESO AUTORIZADO/i)).not.toBeInTheDocument();
  });
});

it('registra automáticamente y distingue el ingreso tras una autorización excepcional', async () => {
  vi.clearAllMocks();
  window.HTMLMediaElement.prototype.play = vi.fn().mockResolvedValue(undefined);
  const user = userEvent.setup();
  let lecturasIngresos = 0;
  const ingresoExcepcional = {
    id_ingreso: 33,
    id_examen: 101,
    id_habilitacion: 55,
    id_asignacion_ambiente: '12',
    id_usuario: 9,
    tipo_ingreso: 'EXCEPCIONAL',
    fecha_hora: '2026-11-20T08:25:00-04:00',
    autorizacion_excepcional: {
      id_audit_log: 99,
      motivo: 'Documentación verificada en puerta',
      fecha_hora: '2026-11-20T08:24:00-04:00',
      autorizado_por: { id_usuario: 7, nombre: 'Docente Prueba' },
    },
    usuario: { id_usuario: 9, nombre: 'Control', apellido: 'Prueba' },
    habilitacion: {
      estudiante: { nombre: 'Carlos', apellido: 'Fernández', ci: '8877665', codigo_universitario: '202099999' },
    },
    asignacion_ambiente: { ambiente: { nombre: 'Aula 12' } },
  };

  api.get.mockImplementation((url) => {
    if (url === '/examenes') {
      return Promise.resolve({ data: [{
        id_examen: 101,
        nombre: 'Primer Parcial - Ingeniería de Software',
        fecha: '2026-11-20',
        hora_inicio: '08:00',
        asignaciones_ambiente: [{ id_asignacion_ambiente: 12, ambiente: { nombre: 'Aula 12' } }],
      }] });
    }
    if (url.startsWith('/ingresos')) {
      lecturasIngresos += 1;
      return Promise.resolve({ data: { data: lecturasIngresos > 1 ? [ingresoExcepcional] : [] } });
    }
    return Promise.resolve({ data: [] });
  });

  api.post
    .mockResolvedValueOnce({ data: {
      metodo: 'CI',
      estudiante: { id: 44, nombres: 'Carlos', apellidos: 'Fernández', ci: '8877665', codigo_sis: '202099999' },
      examen: { id: 101, asignatura: 'Ingeniería de Software' },
      habilitacion: {
        id_habilitacion: 55,
        id_asignacion_ambiente: 12,
        estado: 'HABILITADO',
        habilitado: true,
        autorizacion_excepcional: ingresoExcepcional.autorizacion_excepcional,
      },
    } })
    .mockResolvedValueOnce({ data: ingresoExcepcional });

  render(<ControlIngreso metodoInicial="ci_sis" />);
  await screen.findByText(/Primer Parcial - Ingeniería de Software/i);
  await user.type(screen.getByPlaceholderText(/Ej. 1234567/i), '8877665');
  await user.click(screen.getByRole('button', { name: /Verificar Estudiante/i }));

  await screen.findByRole('button', { name: /Ingreso Registrado Exitosamente/i });
  await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2));
  expect(api.post.mock.calls[1][0]).toBe('/ingresos/confirmar');
  expect(api.post.mock.calls[1][1]).toEqual({
    id_examen: 101,
    id_habilitacion: 55,
    id_asignacion_ambiente: '12',
  });

  expect(await screen.findByText('EXCEPCIONAL')).toBeInTheDocument();
  expect((await screen.findAllByText(/Documentación verificada en puerta/i)).length).toBeGreaterThan(0);
  expect((await screen.findAllByText(/Docente Prueba/i)).length).toBeGreaterThan(0);
  expect(screen.getByText(/Control Prueba/i)).toBeInTheDocument();
});
