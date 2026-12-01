import { Component, inject, signal } from '@angular/core';
import { FormField, FormRoot, form, minLength, required } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

interface ResetPasswordDialogData {
  title?: string;
}

interface ResetPasswordForm {
  temporary_password: string;
}

@Component({
  imports: [
    MatDialogModule,
    MatDividerModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    FormRoot,
    FormField,
  ],
  selector: 'app-frm-reset-password',
  styleUrl: './frm-reset-password.css',
  templateUrl: './frm-reset-password.html',
})
export class FrmResetPassword {
  private readonly data = inject<ResetPasswordDialogData>(MAT_DIALOG_DATA);
  private readonly dialogRef = inject(
    MatDialogRef<FrmResetPassword, string | false | undefined>
  );
  readonly title = this.data.title ?? 'Resetear contraseña';
  private readonly model = signal<ResetPasswordForm>({ temporary_password: '' });

  readonly form = form(this.model, (schema) => {
    required(schema.temporary_password, { message: 'La contraseña temporal es requerida.' });
    minLength(schema.temporary_password, 8, {
      message: 'La contraseña temporal debe tener al menos 8 caracteres.',
    });
  }, {
    submission: {
      action: async () => this.dialogRef.close(this.model().temporary_password),
    },
  });
}
