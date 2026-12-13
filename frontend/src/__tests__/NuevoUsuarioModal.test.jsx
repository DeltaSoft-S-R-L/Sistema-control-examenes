import React from "react";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import NuevoUsuarioModal from "../components/NuevoUsuarioModal";

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock("../services/api", () => ({ default: api }));

afterEach(cleanup);

it("envía las combinaciones de carrera y materia seleccionadas al crear el docente", async () => {
  api.get.mockImplementation(async (url, config) => {
    if (url === "/roles") return { data: [{ id_rol: 2, nombre: "DOCENTE" }] };
    if (url === "/facultades") return { data: [{ id_facultad: 1, nombre: "Tecnología" }, { id_facultad: 2, nombre: "Ciencias" }] };
    if (url === "/carreras") return { data: [{ id_carrera: 3, id_facultad: 1, nombre: "Informática" }, { id_carrera: 4, id_facultad: 2, nombre: "Sistemas" }] };
    const id = Number(config.params.id_carrera);
    return { data: [{ id_asignatura: id + 20, codigo: `MAT-${id}`, nombre: "Programación" }] };
  });
  api.post.mockResolvedValue({ data: { usuario: { id_usuario: 9 } } });
  const { container } = render(<NuevoUsuarioModal isOpen onClose={vi.fn()} />);

  await screen.findByRole("option", { name: "Docente" });
  fireEvent.change(screen.getByLabelText("Rol"), { target: { value: "2" } });
  await screen.findByRole("option", { name: "Tecnología" });
  fireEvent.change(screen.getByLabelText("Facultad"), { target: { value: "1" } });
  expect(screen.queryByRole("option", { name: "Sistemas" })).not.toBeInTheDocument();
  fireEvent.change(screen.getByLabelText("Carrera"), { target: { value: "3" } });
  await screen.findByRole("option", { name: "MAT-3 - Programación" });
  fireEvent.change(screen.getByLabelText("Buscar materia"), { target: { value: "programacion" } });
  fireEvent.change(screen.getByLabelText("Agregar materia"), { target: { value: "23" } });
  fireEvent.change(screen.getByLabelText("Facultad"), { target: { value: "2" } });
  expect(screen.getByLabelText("Carrera")).toHaveValue("");
  fireEvent.change(screen.getByLabelText("Carrera"), { target: { value: "4" } });
  await screen.findByRole("option", { name: "MAT-4 - Programación" });
  fireEvent.change(screen.getByLabelText("Agregar materia"), { target: { value: "24" } });

  fireEvent.change(container.querySelector('input[name="correo"]'), { target: { value: "docente@gmail.com" } });
  fireEvent.submit(container.querySelector("form"));

  await waitFor(() => expect(api.post).toHaveBeenCalledWith("/usuarios", expect.objectContaining({
    id_rol: "2",
    materias: [{ id_carrera: 3, id_asignatura: 23 }, { id_carrera: 4, id_asignatura: 24 }],
  })));
});
