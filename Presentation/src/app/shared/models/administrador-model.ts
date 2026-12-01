export interface AdministradorModel {
  id?: number;
  usuario_id?: number;
  nombre_completo: string;
  username: string;
  password?: string;
}

export interface AdministradorInput {
  nombre_completo: string;
  username: string;
  password?: string;
}

export interface AdministradorCreateInput extends AdministradorInput {
  password: string;
}
