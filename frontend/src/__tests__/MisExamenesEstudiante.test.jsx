import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import api from "../services/api";
import MisExamenes from "../components/estudiantes/MisExamenes";

vi.mock("../services/api", () => ({
  default: { get: vi.fn(), post: vi.fn() },
}));

describe("MisExamenes - Módulo Estudiante (Issue #225)", () => {
  const mockExamenesData = {
    examenes: [
      {
        id_examen: 101,
        nombre: "Examen Final de Redes",
        asignatura: "Redes de Computadoras",
        codigo_asignatura: "RED-301",
        fecha: "2026-12-05",
        hora_inicio: "08:30",
        hora_fin_estimada: "10:30",
        duracion_minutos: 120,
        estado: "EN_CURSO",
        categoria: "ACTIVO",
        estado_habilitacion: "HABILITADO",
        motivo_inhabilitacion: null,
        ambiente: {
          id_ambiente: 1,
          nombre: "Laboratorio de Redes 1",
          codigo: "LAB-RED-1",
        },
        permisos_excepcionales: [
          {
            id: "norma_1",
            tipo: "NORMA_PARTICULAR",
            descripcion: "Uso de laptop autorizado para prueba práctica",
          },
        ],
        incidencias: [],
        tiene_conflicto: false,
        conflictos: [],
      },
      {
        id_examen: 102,
        nombre: "Segundo Parcial de Base de Datos",
        asignatura: "Sistemas de Bases de Datos",
        codigo_asignatura: "BD-201",
        fecha: "2026-12-10",
        hora_inicio: "10:00",
        hora_fin_estimada: "11:30",
        duracion_minutos: 90,
        estado: "PROGRAMADO",
        categoria: "PROXIMO",
        estado_habilitacion: "INHABILITADO",
        motivo_inhabilitacion: "No presentó carnet de identidad actualizado",
        motivo_tipo: "DOCUMENTAL",
        ambiente: {
          id_ambiente: 2,
          nombre: "Aula 691B",
          codigo: "691B",
        },
        permisos_excepcionales: [],
        incidencias: [
          {
            id_incidencia: 5,
            tipo: "ADVERTENCIA",
            descripcion: "Falta previa no justificada en sistema",
          },
        ],
        tiene_conflicto: true,
        conflictos: [
          {
            id_examen: 103,
            nombre: "Examen de Sistemas Operativos",
            asignatura: "Sistemas Operativos",
            horario: "10:30 - 12:00",
            tipo: "TRASLAPE_HORARIO",
            mensaje: "Traslape con Examen de Sistemas Operativos (Sistemas Operativos)",
          },
        ],
      },
      {
        id_examen: 100,
        nombre: "Primer Parcial de Programación",
        asignatura: "Programación III",
        codigo_asignatura: "SIS-211",
        fecha: "2026-11-01",
        hora_inicio: "07:00",
        hora_fin_estimada: "08:30",
        duracion_minutos: 90,
        estado: "FINALIZADO",
        categoria: "ANTERIOR",
        estado_habilitacion: "HABILITADO",
        motivo_inhabilitacion: null,
        ambiente: {
          id_ambiente: 3,
          nombre: "Aula Magna",
          codigo: "AM-1",
        },
        permisos_excepcionales: [],
        incidencias: [],
        tiene_conflicto: false,
        conflictos: [],
      },
    ],
    clasificacion: {
      activos: [
        {
          id_examen: 101,
          nombre: "Examen Final de Redes",
          asignatura: "Redes de Computadoras",
          codigo_asignatura: "RED-301",
          fecha: "2026-12-05",
          hora_inicio: "08:30",
          hora_fin_estimada: "10:30",
          duracion_minutos: 120,
          categoria: "ACTIVO",
          estado_habilitacion: "HABILITADO",
        },
      ],
      proximos: [
        {
          id_examen: 102,
          nombre: "Segundo Parcial de Base de Datos",
          asignatura: "Sistemas de Bases de Datos",
          codigo_asignatura: "BD-201",
          fecha: "2026-12-10",
          hora_inicio: "10:00",
          hora_fin_estimada: "11:30",
          duracion_minutos: 90,
          categoria: "PROXIMO",
          estado_habilitacion: "INHABILITADO",
          motivo_inhabilitacion: "No presentó carnet de identidad actualizado",
          tiene_conflicto: true,
        },
      ],
      anteriores: [
        {
          id_examen: 100,
          nombre: "Primer Parcial de Programación",
          asignatura: "Programación III",
          categoria: "ANTERIOR",
          estado_habilitacion: "HABILITADO",
        },
      ],
    },
    resumen: {
      total: 3,
      activos: 1,
      proximos: 1,
      anteriores: 1,
      con_conflicto: 1,
    },
  };

  beforeEach(() => {
    vi.clearAllMocks();
    api.get.mockResolvedValue({ data: mockExamenesData });
  });

  it("renderiza la lista de exámenes con las pestañas de clasificación", async () => {
    render(<MisExamenes />);

    expect(await screen.findByText(/Mis exámenes/i)).toBeInTheDocument();
    expect(screen.getByText("Todos (3)")).toBeInTheDocument();
    expect(screen.getByText("Activos (1)")).toBeInTheDocument();
    expect(screen.getByText("Próximos (1)")).toBeInTheDocument();
    expect(screen.getByText("Anteriores (1)")).toBeInTheDocument();
    expect(screen.getByText("Con Conflicto (1)")).toBeInTheDocument();

    expect(screen.getByText("Examen Final de Redes")).toBeInTheDocument();
    expect(screen.getByText("Segundo Parcial de Base de Datos")).toBeInTheDocument();
    expect(screen.getByText("Primer Parcial de Programación")).toBeInTheDocument();
  });

  it("filtra por pestaña al hacer clic", async () => {
    render(<MisExamenes />);

    await screen.findByText("Examen Final de Redes");

    // Filtrar por Activos
    fireEvent.click(screen.getByText("Activos (1)"));
    expect(screen.getByText("Examen Final de Redes")).toBeInTheDocument();
    expect(screen.queryByText("Primer Parcial de Programación")).not.toBeInTheDocument();

    // Filtrar por Anteriores
    fireEvent.click(screen.getByText("Anteriores (1)"));
    expect(screen.getByText("Primer Parcial de Programación")).toBeInTheDocument();
    expect(screen.queryByText("Examen Final de Redes")).not.toBeInTheDocument();
  });

  it("muestra horarios, ambientes y estados de habilitación con motivos", async () => {
    render(<MisExamenes />);

    await screen.findByText("Segundo Parcial de Base de Datos");

    expect(screen.getByText("10:00 - 11:30")).toBeInTheDocument();
    expect(screen.getByText("Aula 691B")).toBeInTheDocument();
    expect(screen.getByText("[691B]")).toBeInTheDocument();

    expect(
      screen.getByText(/No presentó carnet de identidad actualizado/i)
    ).toBeInTheDocument();
    expect(screen.getByText(/DOCUMENTAL/i)).toBeInTheDocument();
  });

  it("alerta visualmente de conflictos de traslape", async () => {
    render(<MisExamenes />);

    expect(
      await screen.findByTestId("alerta-conflictos")
    ).toHaveTextContent(/solapamientos de horario/i);

    expect(
      screen.getByText(/Traslape detectado con:/i)
    ).toBeInTheDocument();
    expect(
      screen.getByText(/Traslape con Examen de Sistemas Operativos/i)
    ).toBeInTheDocument();
  });

  it("muestra permisos excepcionales autorizados e incidencias", async () => {
    render(<MisExamenes />);

    await screen.findByText("Examen Final de Redes");

    expect(
      screen.getByText(/Permisos excepcionales autorizados:/i)
    ).toBeInTheDocument();
    expect(
      screen.getByText(/Uso de laptop autorizado para prueba práctica/i)
    ).toBeInTheDocument();

    expect(
      screen.getByText(/Incidencias registradas:/i)
    ).toBeInTheDocument();
    expect(
      screen.getByText(/ADVERTENCIA: Falta previa no justificada en sistema/i)
    ).toBeInTheDocument();
  });

  it("permite refrescar permisos durante el examen con el botón de actualización", async () => {
    render(<MisExamenes />);

    await screen.findByText("Examen Final de Redes");

    const btnRefrescar = screen.getByTestId("btn-actualizar-permisos");
    fireEvent.click(btnRefrescar);

    await waitFor(() => {
      expect(api.get).toHaveBeenCalledWith("/estudiante/examenes");
    });
  });

  it("solicita el QR asociado al examen seleccionado y lo muestra en el modal", async () => {
    const mockQrSvg = "<svg data-testid='qr-svg-icon'></svg>";
    api.get.mockImplementation((path) => {
      if (path === "/estudiante/qr") {
        return Promise.resolve({ data: { qr_svg: mockQrSvg } });
      }
      return Promise.resolve({ data: mockExamenesData });
    });
    render(<MisExamenes habilitarQr />);

    await screen.findByText("Examen Final de Redes");

    const btnQr = screen.getByTestId("btn-ver-qr-101");
    fireEvent.click(btnQr);

    expect(await screen.findByTestId("qr-svg-icon")).toBeInTheDocument();
    expect(api.get).toHaveBeenCalledWith("/estudiante/qr", {
      params: { examen_id: 101 },
    });

    expect(
      await screen.findByText(/QR de Acceso - Examen Final de Redes/i)
    ).toBeInTheDocument();
    expect(
      screen.getAllByText(/Redes de Computadoras/i).length
    ).toBeGreaterThanOrEqual(1);

    // Cerrar modal
    fireEvent.click(screen.getByText("Cerrar"));
    await waitFor(() => {
      expect(
        screen.queryByText(/QR de Acceso - Examen Final de Redes/i)
      ).not.toBeInTheDocument();
    });
  });

  it("solo muestra la acción de QR para exámenes habilitados y con foto válida", async () => {
    const { unmount } = render(<MisExamenes habilitarQr />);

    await screen.findByText("Examen Final de Redes");

    expect(screen.getByTestId("btn-ver-qr-101")).toBeInTheDocument();
    expect(screen.getByTestId("btn-ver-qr-100")).toBeInTheDocument();
    expect(screen.queryByTestId("btn-ver-qr-102")).not.toBeInTheDocument();

    unmount();
    render(<MisExamenes habilitarQr={false} />);
    await screen.findByText("Examen Final de Redes");
    expect(screen.queryByTestId("btn-ver-qr-101")).not.toBeInTheDocument();
  });
});
