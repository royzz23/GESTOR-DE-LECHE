// Ejecutar desde la raíz con node frontend/pruebas.mjs
import { spawn, execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { setTimeout as pausa } from 'node:timers/promises';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
process.chdir(fileURLToPath(new URL('../', import.meta.url)));
// Una base nueva por ejecución. El instalador no reemplaza bases preexistentes.
const env = { ...process.env, YOGUR_TEST: '1', YOGUR_RUN: randomBytes(12).toString('hex') };
const php = (...args) => execFileSync('php', args, { env, encoding: 'utf8' });
const base = (t) => php('pruebas/base.php', t);
const estado = () => JSON.parse(base('ver'));
php('pruebas/preparar.php');
const puertos = [8177, 8178];
const servidores = puertos.map((p) =>
  spawn('php', ['-S', '127.0.0.1:' + p, 'public/index.php'], {
    env,
    windowsHide: true,
    stdio: 'ignore',
  }),
);
let browser;
try {
  await pausa(650);
  assert(servidores.every((s) => s.exitCode === null));
  async function sesion(usuario, port = 8177) {
    let cookie = '';
    const api = async (a, d) => {
      const res = await fetch('http://127.0.0.1:' + port + '/api?a=' + a, {
        redirect: 'manual',
        headers: { cookie, 'X-Taller': '1', 'Content-Type': 'application/json' },
        method: d ? 'POST' : 'GET',
        body: JSON.stringify(d),
      });
      if (res.headers.has('set-cookie')) cookie = res.headers.get('set-cookie').split(';')[0];
      return { status: res.status, location: res.headers.get('location'), text: await res.text() };
    };
    assert.equal((await api('login', { usuario, clave: 'Taller06!' })).status, 200);
    return api;
  }
  const d = await sesion('despacho'),
    otro = await sesion('turno', 8178),
    sur = await sesion('despacho.sur'),
    aud = await sesion('auditoria'),
    as = await sesion('auditoria.sur'),
    alm = await sesion('almacen');
  const datos = { id: 1, version: 1, clave: 'clave-pedido-1' };
  const confirmar = async (api = d, body = datos) => (await api('confirmar', body)).status;
  const inicial = { stock: [8, 6, 10, 4], version: 1, claves: 0, movimientos: 0 };
  const correcto = { stock: [5, 0, 10, 4], version: 2, claves: 1, movimientos: 2 };
  const q = '&desde=2026-12-01&hasta=2026-12-31';
  let informe;
  for (const t of ['P01', 'P02', 'P03', 'P04', 'P05', 'P06', 'P07', 'P08', 'V', 'flujo']) {
    base(t);
    assert.deepEqual(estado(), inicial);
    if (t === 'P05') {
      assert.equal(await confirmar(sur), 403);
      assert.equal((await sur('detalle&id=1')).status, 403);
      assert.equal((await as('csv' + q + '&sede=Centro')).status, 403);
      assert.equal(await confirmar(alm), 403);
      assert.deepEqual(estado(), inicial);
    } else if (t === 'P06') {
      assert.equal(await confirmar(), 500);
      assert.deepEqual(estado(), inicial);
      base('quitar');
      assert.equal(await confirmar(), 303);
      assert.deepEqual(estado(), correcto);
    } else if (t === 'P07') {
      const first = await d('confirmar', datos);
      const retry = await d('confirmar', datos);
      assert.equal(first.status, 303);
      assert.equal(first.location, '/api?a=detalle&id=1');
      assert.deepEqual(retry, first);
      assert.equal(await confirmar(d, { ...datos, cambio: 1 }), 409);
      assert.deepEqual(estado(), correcto);
    } else if (t === 'P08') {
      const result = await Promise.all([
        confirmar(),
        confirmar(otro, { ...datos, clave: 'otra-clave' }),
      ]);
      assert.deepEqual(result.sort(), [303, 409]);
      assert.deepEqual(estado(), correcto);
      assert.deepEqual([(await aud('html' + q)).text, (await aud('csv' + q)).text], informe);
    } else if (t === 'flujo') {
      assert.equal((await d('devolver', { id: 1, version: 1, motivo: ' ' })).status, 422);
      assert.equal(
        (await d('devolver', { id: 1, version: 1, motivo: 'Cambiar cantidad' })).status,
        303,
      );
      const form = { cliente: 'Colegio', fecha: '2026-12-22', documento: 'REF', cajas: 2 };
      assert.equal((await alm('enviar', { ...form, id: 1, version: 1 })).status, 303);
      assert.equal((await alm('enviar', form)).status, 303);
      assert.equal(JSON.parse((await alm('detalle&id=1')).text).versiones.length, 2);
      assert.equal(await confirmar(d, { ...datos, version: 2 }), 303);
    } else {
      assert.equal(await confirmar(), t === 'P03' ? 409 : 303);
      if (t === 'P03') assert.deepEqual(estado(), inicial);
      else
        assert.deepEqual(
          estado().stock,
          { P01: correcto.stock, P02: [8, 1, 10, 4], P04: [3, 2, 10, 4], V: [3, 6, 10, 4] }[t],
        );
      if (t === 'V') {
        const { lotes } = JSON.parse((await d('panel')).text);
        const b = lotes.find((l) => l.codigo === 'B');
        assert.equal(b.retiro, '2026-12-24');
        assert.equal(b.fisicas, 6);
        console.log('24/12: A aporta 5. B conserva sus 6 cajas.');
      }
      if (t === 'P01') {
        assert.deepEqual(estado(), correcto);
        const { lotes } = JSON.parse((await d('panel')).text);
        const a = lotes.find((l) => l.codigo === 'A');
        assert.equal(a.fisicas - a.reservas, 2);
        informe = [(await aud('html' + q)).text, (await aud('csv' + q)).text];
        assert.match(informe[0], /Total<\/td><td>9/);
        assert.match(informe[1], /Total,9,2/);
        assert.doesNotMatch((await as('csv' + q)).text, /Total,9/);
      }
    }
    console.log(t, 'OK', estado());
  }
  base('P01');
  browser = await chromium.launch({ channel: 'msedge', headless: true });
  const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
  page.setDefaultTimeout(6000);
  page.on('pageerror', (e) => console.error(e.message));
  await page.goto('http://127.0.0.1:8177/');
  await page.locator('[name=clave]').fill('Taller06!');
  await page.getByText('Ingresar →').click();
  await page.getByText('Ver →').click();
  await page.getByText('Confirmar despacho').click();
  await page.getByText(/Despacho confirmado/).waitFor();
  await page.getByText('Ver →').click();
  await page.getByText('Comprobante #1').waitFor();
  await page.getByText(/Lote B.*6 cajas despachadas/).waitFor();
  assert.deepEqual(estado(), correcto);
  console.log('Edge P01 OK');
  await page.getByText('Cerrar sesión ↗').click();
  await page.locator('[name=usuario]').fill('auditoria');
  await page.locator('[name=clave]').fill('Taller06!');
  await page.getByText('Ingresar →').click();
  await page.getByRole('button', { name: 'Resumen' }).click();
  await page.getByText('Total', { exact: true }).waitFor();
  const download = page.waitForEvent('download');
  await page.getByText('Descargar CSV ↓').click();
  assert.equal((await download).suggestedFilename(), 'despachos.csv');
  console.log('Edge informe y CSV OK');
} finally {
  await browser?.close();
  servidores.forEach((s) => s.kill());
  base('finalizar');
}
