# Evidencia de pruebas del módulo Docente

Rama `codex/docente-autorizaciones-conflictos`, basada en `origin/dev` (`a700414`).

| Verificación local | Resultado |
| --- | --- |
| PHPUnit en SQLite en memoria, `DocenteControlIncidenciasTest` y suite unitaria | 36 pruebas y 124 aserciones aprobadas |
| Migraciones Laravel sobre PostgreSQL 16 aislado, incluida la resolución de incidencias | Completadas |
| PHPUnit en PostgreSQL aislado, `HabilitacionMasivaTest` | 3 pruebas y 21 aserciones aprobadas |
| Vitest y compilación del frontend | 25 pruebas aprobadas y compilación completada |

La prueba de integración comprueba que una autorización de un docente asignado cambia la verificación por documento de denegada a habilitada y que una nueva consulta del perfil Estudiante devuelve el mismo estado. También verifica el motivo, usuario y fecha de auditoría, el rechazo de duplicados, el límite de horario y la persistencia de la resolución de una incidencia.

## Verificación pendiente en el entorno online

1. En un entorno de pruebas, aplicar la migración de incidencias y elegir un examen activo con un estudiante asociado e inhabilitado.
2. Como docente asignado, registrar una autorización desde Habilitaciones. Verificar el estado por QR o documento desde Control de ingreso y luego volver a cargar el perfil Estudiante.
3. Resolver una incidencia del mismo examen. Recargar la vista y comprobar que el registro conserva la resolución y desaparece del filtro de pendientes.
4. Adjuntar capturas con datos de prueba y vincular el PR a la issue.
