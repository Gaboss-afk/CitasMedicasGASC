import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

const API_URL = environment.servidor;

@Injectable({ providedIn: 'root' })
export class UsuarioService {
  private readonly http = inject(HttpClient);

  changePassword(
    currentPassword: string,
    newPassword: string,
    confirmPassword: string
  ): Observable<unknown> {
    return this.http.patch(`${API_URL}/usuarios/password`, {
      current_password: currentPassword,
      new_password: newPassword,
      confirm_password: confirmPassword,
    });
  }

  resetPassword(userId: number, temporaryPassword: string): Observable<unknown> {
    return this.http.patch(`${API_URL}/usuarios/reset-password/${userId}`, {
      temporary_password: temporaryPassword,
    });
  }
}
