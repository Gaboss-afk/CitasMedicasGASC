import { Component, inject, OnInit, signal } from '@angular/core';
import { FormField, FormRoot, form, maxLength, minLength, required } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import {
  AdministradorCreateInput,
  AdministradorInput,
  AdministradorModel,
} from '../../../shared/models/administrador-model';

interface AdministradorDialogData {
  title: string;
  data?: AdministradorModel;
}

@Component({
  imports: [MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule, FormRoot, FormField],
  selector: 'app-frm-administrador',
  styleUrl: './frm-administrador.css',
  templateUrl: './frm-administrador.html',
})
export class FrmAdministrador implements OnInit {
  titulo = '';
  private readonly dialogRef = inject(MatDialogRef<FrmAdministrador, AdministradorInput | undefined>);
  private readonly data = inject<AdministradorDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;

  private readonly objAdministrador = signal<AdministradorCreateInput>({
    nombre_completo: '',
    username: '',
    password: '',
  });

  readonly frmAdministrador = form(this.objAdministrador, (schema) => {
    required(schema.nombre_completo, { message: 'El nombre completo es requerido.' });
    maxLength(schema.nombre_completo, 150, { message: 'El nombre no puede tener más de 150 caracteres.' });
    required(schema.username, { message: 'El nombre de usuario es requerido.' });
    maxLength(schema.username, 50, { message: 'El nombre de usuario no puede tener más de 50 caracteres.' });

    if (!this.isEditing) {
      required(schema.password, { message: 'La contraseña es requerida.' });
      minLength(schema.password, 8, { message: 'La contraseña debe tener al menos 8 caracteres.' });
    }
  }, {
    submission: {
      action: async () => {
        const { nombre_completo, username, password } = this.objAdministrador();
        const datos: AdministradorInput = this.isEditing
          ? { nombre_completo, username }
          : { nombre_completo, username, password } satisfies AdministradorCreateInput;
        this.dialogRef.close(datos);
      },
    },
  });

  ngOnInit(): void {
    this.titulo = this.data.title;
    if (this.data.data) {
      this.objAdministrador.set({
        nombre_completo: this.data.data.nombre_completo,
        username: this.data.data.username,
        password: '',
      });
    }
  }
}
