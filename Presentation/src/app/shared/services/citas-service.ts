import { HttpClient, httpResource } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable } from 'rxjs';

import { environment } from '../../../environments/environment';
import { CitaEstado, CitaInput, CitasFiltro, CitasRespuesta } from '../models/cita-model';

type ConsultaCitas =
  | { tipo: 'admin'; offset: number; limit: number; filtros: CitasFiltro }
  | { tipo: 'mias' };

type ParametrosCitas = Record<string, string | number>;
const API_URL = environment.servidor;

@Injectable({ providedIn: 'root' })
export class CitasService {
  private readonly http = inject(HttpClient);
  private readonly consulta = signal<ConsultaCitas | null>(null);

  readonly citas = httpResource<CitasRespuesta>(() => {
    const consulta = this.consulta();
    if (consulta === null) {
      return undefined;
    }

    if (consulta.tipo === 'mias') {
      return { url: `${API_URL}/citas/mis-citas` };
    }

    const parametros: ParametrosCitas = {};
    for (const [campo, valor] of Object.entries(consulta.filtros)) {
      if (valor !== undefined && valor !== '') {
        parametros[campo] = valor;
      }
    }

    return {
      url: `${API_URL}/citas/filter/${consulta.offset}/${consulta.limit}`,
      params: parametros,
    };
  });

  filtrar(offset: number, limit: number, filtros: CitasFiltro): void {
    this.consulta.set({ tipo: 'admin', offset, limit, filtros: { ...filtros } });
  }

  misCitas(): void {
    this.consulta.set({ tipo: 'mias' });
  }

  recargar(): void {
    if (this.consulta() !== null) {
      this.citas.reload();
    }
  }

  crear(cita: CitaInput): Observable<unknown> {
    return this.http.post(`${API_URL}/citas`, cita);
  }

  actualizar(id: number, cita: CitaInput): Observable<unknown> {
    return this.http.put(`${API_URL}/citas/${id}`, cita);
  }

  cancelar(id: number): Observable<unknown> {
    return this.http.patch(`${API_URL}/citas/cancel/${id}`, {});
  }

  actualizarEstado(id: number, estado: CitaEstado): Observable<unknown> {
    return this.http.patch(`${API_URL}/citas/estado/${id}`, { estado });
  }

  eliminar(id: number): Observable<unknown> {
    return this.http.delete(`${API_URL}/citas/${id}`);
  }
}
