import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import {
  FormField,
  FormRoot,
  RootFieldContext,
  form,
  minLength,
  required,
  validate,
} from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { DialogoGeneral } from '../dialogo-general/dialogo-general';
import { UsuarioService } from '../../../shared/services/usuario-service';

interface ChangePasswordForm {
  current_password: string;
  new_password: string;
  confirm_password: string;
}

@Component({
  imports: [
    MatCardModule,
    MatButtonModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    FormRoot,
    FormField,
  ],
  selector: 'app-frm-change-passw',
  styleUrl: './frm-change-passw.css',
  templateUrl: './frm-change-passw.html',
})
export class FrmChangePassw {
  private readonly usuarioService = inject(UsuarioService);
  private readonly dialog = inject(MatDialog);
  readonly saving = signal(false);

  private readonly model = signal<ChangePasswordForm>({
    current_password: '',
    new_password: '',
    confirm_password: '',
  });

  readonly frmPassword = form(this.model, (schema) => {
    required(schema.current_password, { message: 'La contraseña actual es obligatoria.' });
    required(schema.new_password, { message: 'La nueva contraseña es obligatoria.' });
    minLength(schema.new_password, 8, {
      message: 'La nueva contraseña debe tener al menos 8 caracteres.',
    });
    validate(schema.new_password, (context: RootFieldContext<string>) => {
      const newPassword = context.value();
      return newPassword !== '' && newPassword === this.model().current_password
        ? { kind: 'same-password', message: 'La nueva contraseña debe ser distinta de la actual.' }
        : null;
    });
    required(schema.confirm_password, { message: 'La confirmación es obligatoria.' });
    validate(schema.confirm_password, (context: RootFieldContext<string>) => {
      const confirmation = context.value();
      return confirmation !== '' && confirmation !== this.model().new_password
        ? { kind: 'password-mismatch', message: 'Las contraseñas nuevas no coinciden.' }
        : null;
    });
  }, {
    submission: {
      action: async () => this.submitChange(),
    },
  });

  private submitChange(): void {
    if (this.saving()) {
      return;
    }

    const { current_password, new_password, confirm_password } = this.model();
    this.saving.set(true);
    this.usuarioService.changePassword(current_password, new_password, confirm_password).subscribe({
      next: () => {
        this.model.set({
          current_password: '',
          new_password: '',
          confirm_password: '',
        });
        this.showMessage('check', 'La contraseña se actualizó correctamente.');
      },
      error: (error: unknown) => {
        this.saving.set(false);
        this.showMessage('error', this.errorMessage(error));
      },
      complete: () => this.saving.set(false),
    });
  }

  private showMessage(icono: string, texto: string): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: { icono, texto, textoAceptar: 'Aceptar' },
    });
  }

  private errorMessage(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const response = error.error as {
        error?: string;
        errors?: Record<string, string>;
      } | null;
      return response?.error
        ?? (response?.errors ? Object.values(response.errors)[0] : undefined)
        ?? `No se pudo actualizar la contraseña (HTTP ${error.status}).`;
    }

    return 'No se pudo actualizar la contraseña.';
  }
}
