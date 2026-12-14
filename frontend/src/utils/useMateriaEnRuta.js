import { useEffect } from 'react';
import { useSearchParams } from 'react-router-dom';

export default function useMateriaEnRuta(materias, esDocente) {
  const [params, setParams] = useSearchParams();
  const solicitada = esDocente ? params.get('id_asignatura') || '' : '';
  const activa = materias.find((materia) => String(materia.id_asignatura) === solicitada) ?? materias[0];
  const idMateria = esDocente && activa ? String(activa.id_asignatura) : '';

  useEffect(() => {
    if (!idMateria || idMateria === solicitada) return;
    const siguientes = new URLSearchParams(params);
    siguientes.set('id_asignatura', idMateria);
    setParams(siguientes, { replace: true });
  }, [idMateria, solicitada, params, setParams]);

  const cambiarMateria = (id) => {
    const siguientes = new URLSearchParams(params);
    siguientes.set('id_asignatura', id);
    setParams(siguientes);
  };

  return [idMateria, cambiarMateria];
}
