const DB_NAME = 'control-examenes-offline';
const DB_VERSION = 1;
const DB_STORE = 'habilitaciones';

function abrirBase() {
  return new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) {
      reject(new Error('Este navegador no permite guardar acciones sin conexión.'));
      return;
    }
    const request = indexedDB.open(DB_NAME, DB_VERSION);
    request.onupgradeneeded = () => {
      const db = request.result;
      if (!db.objectStoreNames.contains(DB_STORE)) db.createObjectStore(DB_STORE, { keyPath: 'client_id' });
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}

export async function guardarDecisionOffline(decision) {
  const db = await abrirBase();
  const accion = {
    ...decision,
    client_id: crypto.randomUUID(),
    creada_en: new Date().toISOString(),
    estado_sincronizacion: 'PENDIENTE',
  };
  await new Promise((resolve, reject) => {
    const request = db.transaction(DB_STORE, 'readwrite').objectStore(DB_STORE).put(accion);
    request.onsuccess = resolve;
    request.onerror = () => reject(request.error);
  });
  db.close();
  return accion;
}

export async function guardarIngresoOffline(ingreso) {
  return guardarDecisionOffline({ ...ingreso, tipo_offline: 'INGRESO' });
}

// La caché es opcional. Las decisiones e ingresos pendientes sí deben
// propagar los errores de persistencia para no dar por guardada una acción.
async function usarCache(operacion) {
  let db;
  try {
    if (!window.indexedDB) return null;
    db = await abrirBase();
    return await operacion(db);
  } catch (error) {
    console.warn('Caché local no disponible:', error);
    return null;
  } finally {
    db?.close();
  }
}

export async function guardarCacheOffline(clave, datos) {
  return usarCache((db) => new Promise((resolve, reject) => {
    const transaction = db.transaction(DB_STORE, 'readwrite');
    transaction.oncomplete = () => resolve();
    transaction.onabort = () => reject(transaction.error);
    transaction.objectStore(DB_STORE).put({
      client_id: `cache:${clave}`,
      estado_sincronizacion: 'CACHE',
      datos,
      actualizado_en: new Date().toISOString(),
    });
  }));
}

export async function leerCacheOffline(clave) {
  const entrada = await usarCache((db) => new Promise((resolve, reject) => {
    const request = db.transaction(DB_STORE, 'readonly').objectStore(DB_STORE).get(`cache:${clave}`);
    request.onsuccess = () => resolve(request.result || null);
    request.onerror = () => reject(request.error);
  }));
  return entrada?.datos ?? null;
}

export async function listarDecisionesOffline(idUsuario) {
  const db = await abrirBase();
  const acciones = await new Promise((resolve, reject) => {
    const request = db.transaction(DB_STORE, 'readonly').objectStore(DB_STORE).getAll();
    request.onsuccess = () => resolve(request.result || []);
    request.onerror = () => reject(request.error);
  });
  db.close();
  return acciones
    .filter((accion) => accion.estado_sincronizacion === 'PENDIENTE' && accion.tipo_offline !== 'INGRESO' && String(accion.id_usuario) === String(idUsuario))
    .sort((a, b) => a.creada_en.localeCompare(b.creada_en));
}

export async function listarIngresosOffline(idUsuario) {
  const db = await abrirBase();
  const acciones = await new Promise((resolve, reject) => {
    const request = db.transaction(DB_STORE, 'readonly').objectStore(DB_STORE).getAll();
    request.onsuccess = () => resolve(request.result || []);
    request.onerror = () => reject(request.error);
  });
  db.close();
  return acciones
    .filter((accion) => accion.estado_sincronizacion === 'PENDIENTE' && accion.tipo_offline === 'INGRESO' && String(accion.id_usuario) === String(idUsuario))
    .sort((a, b) => a.creada_en.localeCompare(b.creada_en));
}

export async function eliminarDecisionesOffline(clientIds) {
  if (!clientIds.length) return;
  const db = await abrirBase();
  await new Promise((resolve, reject) => {
    const store = db.transaction(DB_STORE, 'readwrite').objectStore(DB_STORE);
    clientIds.forEach((clientId) => store.delete(clientId));
    const transaction = store.transaction;
    transaction.oncomplete = resolve;
    transaction.onerror = () => reject(transaction.error);
    transaction.onabort = () => reject(transaction.error);
  });
  db.close();
}
