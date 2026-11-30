export interface PacienteModel {
  id: number;
  usuario_id?: number;
  cedula: string;
  nombre_completo: string;
  fecha_nacimiento: string;
  telefono: string | null;
  username?: string;
}

export interface PacienteCreateInput {
  cedula: string;
  nombre_completo: string;
  fecha_nacimiento: string;
  telefono: string | null;
  username: string;
  password: string;
}

export interface PacienteUpdateInput {
  cedula: string;
  nombre_completo: string;
  fecha_nacimiento: string;
  telefono: string | null;
}

export type PacienteInput = PacienteCreateInput | PacienteUpdateInput;
