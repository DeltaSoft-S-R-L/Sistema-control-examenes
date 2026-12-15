import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import React from 'react';
import { MemoryRouter } from 'react-router-dom';
import ControlIngreso, { RutaControlIngreso } from '../pages/ControlIngreso';
import VerificacionMovil from '../pages/VerificacionMovil';
import StudentCard from '../components/estudiantes/StudentCard';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../services/offlineHabilitaciones', () => ({
  eliminarDecisionesOffline: vi.fn().mockResolvedValue(undefined),
  guardarCacheOffline: vi.fn().mockResolvedValue(undefined),
  leerCacheOffline: vi.fn().mockResolvedValue(null),
  guardarIngresoOffline: vi.fn().mockResolvedValue({ client_id: 'offline-test' }),
  listarIngresosOffline: vi.fn().mockResolvedValue([]),
}));

describe('HU-179: tarjeta ámbar por discrepancia de aula', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    global.navigator.vibrate = vi.fn();
    window.HTMLMediaElement.prototype.play = vi.fn().mockResolvedValue(undefined);
    api.get.mockImplementation((url) => {
      if (url === '/examenes') return Promise.resolve({ data: { data: [{
        id_examen: 1,
        nombre: 'Examen de Cálculo',
        fecha: '2026-11-15',
        hora_inicio: '08:00',
        asignaciones_ambiente: [{ id_asignacion_ambiente: 10, ambiente: { nombre: 'Aula B' } }],
      }] } });
      if (url.includes('/inhabilitacion')) return Promise.resolve({ data: {
        estado: 'HABILITADO', id_habilitacion: 50, id_asignacion_ambiente: 10,
      } });
      return Promise.resolve({ data: {} });
    });
  });

  it('muestra la tarjeta ámbar cuando el servidor rechaza el aula al confirmar el ingreso', async () => {
    const user = userEvent.setup();
    api.post
      .mockResolvedValueOnce({
        data: {
          estudiante: {
            id: 7,
            nombres: 'María',
            apellidos: 'Gómez',
            ci: '1234567',
            codigo_sis: '2020123',
          },
          examen: {
            id: 1,
            asignatura: 'Cálculo',
            fecha: '2026-11-15',
          },
          habilitacion: {
            estado: 'HABILITADO',
            habilitado: true,
            id_habilitacion: 50,
            id_asignacion_ambiente: 10,
          },
        },
      })
      .mockRejectedValueOnce({ response: { status: 422, data: {
        code: 'AULA_INCORRECTA',
        ambiente_asignado: { nombre: 'Laboratorio 3', bloque: 'B', piso: '2' },
      } } });

    render(<ControlIngreso metodoInicial="ci_sis" />);
    await user.type(await screen.findByPlaceholderText(/Ej. 1234567/i), '1234567');
    await user.click(screen.getByRole('button', { name: /Verificar Estudiante/i }));

    await screen.findByRole('button', { name: /Autorizar e Ingresar/i });
    await user.click(screen.getByRole('button', { name: /Autorizar e Ingresar/i }));

    expect(await screen.findByText(/DEBE DIRIGIRSE AL AULA:/i)).toBeInTheDocument();
    expect(screen.getByText('Laboratorio 3')).toBeInTheDocument();
    expect(screen.getByText(/Bloque:/i)).toBeInTheDocument();
    expect(screen.getByText(/Piso:/i)).toBeInTheDocument();
    expect(screen.getByText(/María Gómez/i)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Autorizar e Ingresar/i })).not.toBeInTheDocument();
    expect(screen.queryByText(/Ingreso Registrado Exitosamente/i)).not.toBeInTheDocument();
  });

  it('muestra ubicación genérica cuando el backend no separa bloque y piso', () => {
    render(<StudentCard
      estudiante={{ nombre: 'Ana', apellido: 'Pérez', ci: '1234567' }}
      habilitacion={{ estado: 'AULA_INCORRECTA', ambiente_asignado: { nombre: 'Aula 5', ubicacion: 'Edificio Norte' } }}
      onSiguiente={vi.fn()}
    />);

    expect(screen.getByText(/Aula 5/i)).toBeInTheDocument();
    expect(screen.getByText(/Ubicación:/i)).toBeInTheDocument();
    expect(screen.queryByText(/Bloque:/i)).not.toBeInTheDocument();
  });
});

describe('Issue #240: alcance del personal de control en puerta', () => {
  const examenesAsignados = [
    {
      id_examen: 1,
      nombre: 'Examen Uno',
      asignaciones_ambiente: [{ id_asignacion_ambiente: 10, ambiente: { nombre: 'Aula A' } }],
    },
    {
      id_examen: 2,
      nombre: 'Examen Dos',
      asignaciones_ambiente: [{ id_asignacion_ambiente: 20, ambiente: { nombre: 'Aula C' } }],
    },
  ];

  beforeEach(() => {
    vi.clearAllMocks();
    localStorage.setItem('usuario', JSON.stringify({ rol: 'CONTROL_INGRESO' }));
    api.get.mockImplementation(async (url) => ({
      data: { data: url === '/examenes' ? examenesAsignados : [] },
    }));
  });

  afterEach(() => localStorage.clear());

  it('muestra solo el catálogo autorizado y permite alternar entre sus dos ámbitos', async () => {
    const user = userEvent.setup();
    render(<MemoryRouter initialEntries={['/control-ingreso']}><RutaControlIngreso metodoInicial="ci_sis" /></MemoryRouter>);
    await screen.findByRole('option', { name: 'Aula A' });

    const examen = screen.getByRole('combobox', { name: /sesión de examen/i });
    const ambiente = screen.getByRole('combobox', { name: /ambiente asignado/i });
    expect(examen.options).toHaveLength(2);
    expect(ambiente.options).toHaveLength(1);
    expect(ambiente).toHaveValue('10');
    expect(screen.queryByRole('option', { name: /Aula B|Examen Tres/i })).toBeNull();

    await user.selectOptions(examen, '2');
    expect(ambiente).toHaveValue('20');
    expect(ambiente.options).toHaveLength(1);
    expect(screen.queryByRole('option', { name: 'Aula A' })).toBeNull();
    expect(screen.getByRole('button', { name: /verificar estudiante/i })).toBeEnabled();
  });

  it('muestra estudiantes de su ambiente y los habilitados para cualquier ambiente', async () => {
    api.get.mockImplementation(async (url) => {
      if (url === '/examenes') return { data: { data: examenesAsignados } };
      if (url === '/examenes/1') return { data: { habilitaciones: [
        {
          id_habilitacion: 101,
          id_asignacion_ambiente: 10,
          estado: 'HABILITADO',
          estudiante: { nombre: 'Ana', apellido: 'Asignada', ci: '123456', codigo_universitario: 'SIS-123' },
        },
        {
          id_habilitacion: 102,
          id_asignacion_ambiente: null,
          estado: 'HABILITADO',
          estudiante: { nombre: 'Luis', apellido: 'Sin Aula', ci: '654321', codigo_universitario: 'SIS-456' },
        },
        {
          id_habilitacion: 103,
          id_asignacion_ambiente: 99,
          estado: 'HABILITADO',
          estudiante: { nombre: 'Eva', apellido: 'Otra Sala', ci: '111111', codigo_universitario: 'SIS-789' },
        },
      ] } };
      return { data: { data: [] } };
    });

    render(<MemoryRouter initialEntries={['/control-ingreso']}><RutaControlIngreso /></MemoryRouter>);

    expect(await screen.findByText('Ana Asignada')).toBeInTheDocument();
    expect(screen.getByText('Luis Sin Aula')).toBeInTheDocument();
    expect(screen.getByText(/Cualquier ambiente/i)).toBeInTheDocument();
    expect(screen.queryByText('Eva Otra Sala')).not.toBeInTheDocument();
  });

  it.each([
    '/control-ingreso?examen=3',
    '/control-ingreso?examen=1&ambiente=99',
    '/control-ingreso?examen=1&ambiente=20',
  ])('deniega la URL %s y no consulta ingresos ni inicia verificaciones', async (url) => {
    render(<MemoryRouter initialEntries={[url]}><RutaControlIngreso /></MemoryRouter>);
    expect(await screen.findByRole('alert')).toHaveTextContent(/no tienes asignado/i);
    expect(screen.queryByRole('button', { name: /verificar|escanear/i })).toBeNull();
    expect(api.get.mock.calls.map(([ruta]) => ruta)).toEqual(['/examenes']);
    expect(api.post).not.toHaveBeenCalled();
  });

  it('abre un ámbito autorizado desde la URL y evita operar antes de cargarlo', async () => {
    render(<MemoryRouter initialEntries={['/control-ingreso?examen=2&ambiente=20']}>
      <RutaControlIngreso metodoInicial="ci_sis" />
    </MemoryRouter>);

    expect(screen.getByRole('button', { name: /verificar estudiante/i })).toBeDisabled();
    await screen.findByRole('option', { name: 'Aula C' });
    expect(screen.getByRole('combobox', { name: /sesión de examen/i })).toHaveValue('2');
    expect(screen.getByRole('combobox', { name: /ambiente asignado/i })).toHaveValue('20');
    await waitFor(() => expect(screen.getByRole('button', { name: /verificar estudiante/i })).toBeEnabled());
    await waitFor(() => {
      expect(api.get).toHaveBeenCalledWith('/habilitaciones', { params: { id_examen: '2', per_page: 1000 } });
      const rutas = api.get.mock.calls.map(([ruta]) => ruta);
      expect(rutas).toContain('/examenes');
      expect(rutas).toContain('/ingresos?id_examen=2');
      expect(rutas).toContain('/examenes/2');
    });
  });

  it('aplica el mismo filtro y bloqueo en la ruta móvil', async () => {
    const vista = render(<MemoryRouter initialEntries={['/verificacion-movil?examen=2&ambiente=20']}>
      <VerificacionMovil />
    </MemoryRouter>);
    await screen.findByRole('option', { name: 'Aula C' });
    await waitFor(() => expect(screen.getByRole('button', { name: /activar cámara del celular/i })).toBeEnabled());
    expect(screen.queryByRole('option', { name: 'Aula A' })).toBeNull();
    vista.unmount();

    render(<MemoryRouter initialEntries={['/verificacion-movil?examen=2&ambiente=10']}>
      <VerificacionMovil />
    </MemoryRouter>);
    expect(await screen.findByRole('alert')).toHaveTextContent(/no tienes asignado/i);
    expect(screen.queryByRole('button', { name: /activar cámara/i })).toBeNull();
  });
});
