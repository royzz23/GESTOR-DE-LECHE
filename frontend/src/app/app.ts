import { Component, ChangeDetectorRef, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatePipe } from '@angular/common';

interface Cuenta {
  id: number;
  usuario: string;
  rol: string;
  sede: string;
}
interface Lote {
  codigo: string;
  retiro: string;
  fisicas: number;
  reservas: number;
  bloqueado: number;
}
interface Solicitud {
  id: number;
  version: number;
  cliente: string;
  documento: string;
  fecha: string;
  cajas: number;
}
interface Pedido extends Solicitud {
  autor: number;
  estado: string;
  usuario: string;
}
interface Panel {
  usuario: Cuenta;
  pedidos: Pedido[];
  lotes: Lote[];
}
interface Expediente {
  versiones: (Solicitud & { revision: number })[];
  historial: {
    momento: string;
    usuario: string;
    accion: string;
    motivo: string;
    version: number;
  }[];
  movimientos: { codigo: string; cajas: number; saldo: number }[];
}

@Component({ selector: 'app-root', imports: [FormsModule, DatePipe], templateUrl: './app.html' })
export class App {
  private cd = inject(ChangeDetectorRef);
  panel?: Panel;
  pedido?: Pedido;
  detalle?: Expediente;
  pantalla = 'Pedidos';
  usuario = 'despacho';
  clave = '';
  claveVisible = false;
  error = '';
  aviso = '';
  filtro = '';
  motivo = '';
  ocupado = false;
  editar = false;
  devolver = false;
  fecha = '2026-12-22';
  desde = '2026-12-01';
  hasta = '2026-12-31';
  informe = '';
  descarga = '';
  form: Solicitud = this.nuevo();
  // La clave se conserva entre reintentos del mismo expediente abierto.
  private envio = '';
  constructor() {
    void this.tarea(async () => {
      await this.cargar();
    }, true);
  }
  imprimir() {
    window.print();
  }
  nuevo() {
    return { id: 0, version: 0, cliente: '', documento: '', fecha: this.fecha, cajas: 1 };
  }
  get lista() {
    return (
      this.panel?.pedidos.filter((p) =>
        [p.id, p.cliente, p.documento, p.estado]
          .join(' ')
          .toLowerCase()
          .includes(this.filtro.toLowerCase()),
      ) ?? []
    );
  }
  get pendientes() {
    return this.panel?.pedidos.filter((p) => p.estado === 'En revisión').length;
  }
  libres(l: Lote, f: string) {
    return l.bloqueado || l.retiro <= f ? 0 : l.fisicas - l.reservas;
  }
  total(f: string) {
    return this.panel?.lotes.reduce((a, l) => a + this.libres(l, f), 0) ?? 0;
  }
  // Simulación informativa. PHP repite el cálculo bajo bloqueo al confirmar.
  plan(p: Solicitud) {
    let faltan = p.cajas;
    return this.panel?.lotes
      .map((l) => {
        const n = Math.min(faltan, this.libres(l, p.fecha));
        faltan -= n;
        return n > 0 ? l.codigo + ' × ' + n : '';
      })
      .filter(Boolean)
      .join('   ·   ');
  }
  private async api<T>(accion: string, body?: object): Promise<T> {
    const res = await fetch(
      '/api?a=' + accion,
      body
        ? {
            method: 'POST',
            headers: { 'X-Taller': '1', 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
          }
        : {},
    );
    if (res.status === 401) this.panel = undefined;
    if (!res.ok) throw Error((await res.json()).error);
    return accion.startsWith('html') ? ((await res.text()) as T) : await res.json();
  }
  async tarea(fn: () => Promise<void>, inicio = false) {
    if (this.ocupado) return;
    this.ocupado = true;
    this.error = this.aviso = '';
    try {
      await fn();
    } catch (e) {
      if (!inicio || String(e) !== 'Error: Inicia sesión') this.error = (e as Error).message;
    } finally {
      this.ocupado = false;
      this.cd.markForCheck();
    }
  }
  async cargar() {
    this.panel = await this.api<Panel>('panel');
  }
  login() {
    this.claveVisible = false;
    void this.tarea(async () => {
      this.panel = await this.api<Panel>('login', { usuario: this.usuario, clave: this.clave });
      this.clave = '';
      this.ir('Pedidos');
    });
  }
  salir() {
    void this.tarea(async () => {
      await this.api('salir', {});
      this.panel = undefined;
      this.ir('Pedidos');
    });
  }
  ir(n: string) {
    this.pantalla = n;
    this.pedido = this.detalle = undefined;
    this.editar = this.devolver = false;
    this.error = this.aviso = this.filtro = this.informe = this.descarga = this.motivo = '';
    if (n === 'Resumen') this.reporte();
  }
  actualizar() {
    void this.tarea(async () => {
      await this.cargar();
      this.ir('Pedidos');
    });
  }
  abrir(p: Pedido) {
    void this.tarea(async () => {
      this.detalle = await this.api<Expediente>('detalle&id=' + p.id);
      this.pedido = p;
      this.envio = crypto.randomUUID();
      this.motivo = '';
    });
  }
  formulario(p?: Pedido) {
    this.form = p
      ? {
          id: p.id,
          version: p.version,
          cliente: p.cliente,
          documento: p.documento,
          fecha: p.fecha,
          cajas: p.cajas,
        }
      : this.nuevo();
    this.editar = true;
    this.error = this.aviso = '';
  }
  guardar(a: string) {
    void this.tarea(async () => {
      const p = this.pedido;
      const datos =
        a === 'enviar'
          ? this.form
          : {
              id: p?.id,
              version: p?.version,
              ...(a === 'confirmar' ? { clave: this.envio } : { motivo: this.motivo }),
            };
      await this.api(a, datos);
      this.ir('Pedidos');
      this.aviso =
        a === 'confirmar'
          ? 'Despacho confirmado. Consulta el comprobante en el expediente.'
          : a === 'devolver'
            ? 'Pedido devuelto.'
            : 'Pedido enviado a revisión.';
      await this.cargar();
    });
  }
  reporte() {
    void this.tarea(async () => {
      const q = '&desde=' + this.desde + '&hasta=' + this.hasta;
      this.informe = await this.api<string>('html' + q);
      this.descarga = '/api?a=csv' + q;
    });
  }
}
