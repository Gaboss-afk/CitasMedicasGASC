export type CitaEstado = 'Programada' | 'Completada' | 'Cancelada';

export interface CitaModel {
  id: number;
  paciente_id: number;
  medico_id: number;
  fecha_hora: string;
  estado: CitaEstado;
  motivo: string | null;
  paciente_nombre: string;
  medico_nombre: string;
}

export interface CitaInput {
  paciente_id: number;
  medico_id: number;
  fecha_hora: string;
  motivo?: string | null;
}

export interface CitasFiltro {
  estado?: CitaEstado;
  medico_id?: number;
  paciente_id?: number;
  fecha_inicio?: string;
  fecha_fin?: string;
}

export interface CitasRespuesta {
  data: CitaModel[];
  pagination?: {
    offset: number;
    limit: number;
    total: number;
  };
}
