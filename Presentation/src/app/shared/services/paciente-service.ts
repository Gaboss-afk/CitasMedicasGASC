import { HttpClient, httpResource } from '@angular/common/http';
import { inject, Injectable, signal } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { PacienteInput, PacienteModel } from '../models/paciente-model';

type ParametrosPaciente = Record<string, string | number | boolean>;
const API_URL = environment.servidor;

interface RespuestaPacientes {
  data: PacienteModel[];
  pagination: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface RespuestaPaciente {
  data: PacienteModel | null;
}

@Injectable({ providedIn: 'root' })
export class PacienteService {
  private readonly parametros = signal<ParametrosPaciente | null>(null);
  private readonly pacienteId = signal<number | null>(null);
  private readonly pagina = signal({ offset: 0, limit: 5 });
  private readonly http = inject(HttpClient);

  readonly pacientes = httpResource<RespuestaPacientes>(() => {
    const parametros = this.parametros();
    const { offset, limit } = this.pagina();
    if (parametros === null) {
      return undefined;
    }

    return {
      url: `${API_URL}/pacientes/filter/${offset}/${limit}`,
      params: parametros,
    };
  });

  readonly pacientePorId = httpResource<RespuestaPaciente>(() => {
    const id = this.pacienteId();
    return id === null ? undefined : `${API_URL}/pacientes/${id}`;
  });

  filtrar(parametros: ParametrosPaciente): void {
    this.pagina.update((pagina) => ({ ...pagina, offset: 0 }));
    this.parametros.set({ ...parametros });
  }

  paginar(offset: number, limit: number): void {
    this.pagina.set({ offset, limit });
  }

  buscarPorId(id: number): void {
    this.pacienteId.set(id);
  }

  listar(): Observable<{ data: PacienteModel[] }> {
    return this.http.get<{ data: PacienteModel[] }>(`${API_URL}/pacientes`);
  }

  guardar(datos: PacienteInput, id?: number): Observable<unknown> {
    if (id !== undefined) {
      return this.http.put(`${API_URL}/pacientes/${id}`, datos);
    }

    return this.http.post(`${API_URL}/pacientes`, datos);
  }

  eliminar(id: number): Observable<unknown> {
    return this.http.delete(`${API_URL}/pacientes/${id}`);
  }
}
