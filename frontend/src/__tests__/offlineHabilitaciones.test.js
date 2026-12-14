import { afterEach, expect, it, vi } from 'vitest';
import {
  guardarCacheOffline, guardarIngresoOffline, leerCacheOffline,
} from '../services/offlineHabilitaciones';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

it('permite usar la aplicación sin caché si IndexedDB no está disponible', async () => {
  vi.stubGlobal('indexedDB', undefined);
  await expect(guardarCacheOffline('examenes', [])).resolves.toBeNull();
  await expect(leerCacheOffline('examenes')).resolves.toBeNull();
});

it('tolera el bloqueo de la caché pero informa si un ingreso no se guardó', async () => {
  const bloqueo = new DOMException('Acceso denegado', 'SecurityError');
  vi.stubGlobal('indexedDB', { open: () => { throw bloqueo; } });
  const aviso = vi.spyOn(console, 'warn').mockImplementation(() => {});
  await expect(guardarCacheOffline('examenes', [])).resolves.toBeNull();
  expect(aviso).toHaveBeenCalledWith(expect.any(String), bloqueo);
  await expect(guardarIngresoOffline({ id_examen: 1 })).rejects.toBe(bloqueo);
});
