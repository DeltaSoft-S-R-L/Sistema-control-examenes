const normalizarBusqueda = (texto) => texto
  .normalize("NFD")
  .replace(/[\u0300-\u036f]/g, "")
  .toLocaleLowerCase();

export function filtrarMaterias(materias, busqueda) {
  const termino = normalizarBusqueda(busqueda.trim());
  return materias.filter(({ nombre, codigo }) =>
    normalizarBusqueda(`${nombre} ${codigo}`).includes(termino)
  );
}
