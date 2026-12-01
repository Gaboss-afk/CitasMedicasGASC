import { Component, inject, OnInit, signal } from '@angular/core';
import {
  FormField,
  FormRoot,
  RootFieldContext,
  SchemaPath,
  form,
  maxLength,
  minLength,
  required,
  validate,
} from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { PacienteCreateInput, PacienteInput, PacienteModel } from '../../../shared/models/paciente-model';

function matchesPattern(
  field: SchemaPath<string>,
  pattern: RegExp,
  message: string,
  optional = false
) {
  return validate(field, (context: RootFieldContext<string>): { kind: string; message: string } | null => {
    const value = context.value();
    return (optional && !value) || pattern.test(value) ? null : { kind: 'pattern', message };
  });
}

interface PacienteDialogData {
  title: string;
  data?: PacienteModel;
  info?: boolean;
}

interface PacienteForm {
  cedula: string;
  nombre_completo: string;
  fecha_nacimiento: string;
  telefono: string;
  username: string;
  password: string;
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
  selector: 'app-frm-paciente',
  styleUrl: './frm-paciente.css',
  templateUrl: './frm-paciente.html',
})
export class FrmPaciente implements OnInit {
  titulo = '';
  private readonly dialogRef = inject(MatDialogRef<FrmPaciente, PacienteInput | undefined>);
  private readonly data = inject<PacienteDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;
  readonly isInfo = this.data.info === true;

  readonly objPaciente = signal<PacienteForm>({
    cedula: '',
    nombre_completo: '',
    fecha_nacimiento: '',
    telefono: '',
    username: '',
    password: '',
  });

  readonly frmPaciente = form(this.objPaciente, (schema) => {
    required(schema.cedula, { message: 'La cédula es requerida.' });
    maxLength(schema.cedula, 20, { message: 'La cédula no puede tener más de 20 caracteres.' });
    matchesPattern(
      schema.cedula,
      /^(?:[1-9][0-9]{8}|5[0-9]{11})$/,
      'Use 9 dígitos o un DIMEX de 12 dígitos iniciado en 5.'
    );

    required(schema.nombre_completo, { message: 'El nombre completo es requerido.' });
    minLength(schema.nombre_completo, 11, { message: 'El nombre debe tener al menos 11 caracteres.' });
    maxLength(schema.nombre_completo, 150, { message: 'El nombre no puede tener más de 150 caracteres.' });
    matchesPattern(
      schema.nombre_completo,
      /^[A-Za-zÑñÁÉÍÓÚáéíóú]{2,}(?: [A-Za-zÑñÁÉÍÓÚáéíóú]{2,}){1,3}$/,
      'Formato de nombre inválido.'
    );

    required(schema.fecha_nacimiento, { message: 'La fecha de nacimiento es requerida.' });
    matchesPattern(schema.fecha_nacimiento, /^\d{4}-\d{2}-\d{2}$/, 'Use el formato AAAA-MM-DD.');
    matchesPattern(
      schema.telefono,
      /^[2-9][0-9]{3}-[0-9]{4}$/,
      'Use el formato ####-####.',
      true
    );

    if (!this.isEditing) {
      required(schema.username, { message: 'El nombre de usuario es requerido.' });
      minLength(schema.username, 8, { message: 'El usuario debe tener al menos 8 caracteres.' });
      maxLength(schema.username, 16, { message: 'El usuario no puede tener más de 16 caracteres.' });
      matchesPattern(schema.username, /^[a-z0-9]{8,16}$/, 'Use minúsculas y números, sin espacios.');

      required(schema.password, { message: 'La contraseña es requerida.' });
      minLength(schema.password, 8, { message: 'La contraseña debe tener al menos 8 caracteres.' });
      maxLength(schema.password, 16, { message: 'La contraseña no puede tener más de 16 caracteres.' });
      matchesPattern(
        schema.password,
        /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[#$@*])[\s\S]{8,16}$/,
        'Incluya mayúscula, minúscula, número y un símbolo (#$@*).'
      );
    }
  }, {
    submission: {
      action: async () => {
        if (this.isInfo) {
          return;
        }

        const { cedula, nombre_completo, fecha_nacimiento, telefono, username, password } = this.objPaciente();
        const perfil = {
          cedula,
          nombre_completo,
          fecha_nacimiento,
          telefono: telefono.trim() || null,
        };
        const paciente: PacienteInput = this.isEditing
          ? perfil
          : { ...perfil, username, password } satisfies PacienteCreateInput;
        this.dialogRef.close(paciente);
      },
    },
  });

  ngOnInit(): void {
    this.titulo = this.data.title;
    if (this.data.data) {
      this.objPaciente.set({
        cedula: this.data.data.cedula,
        nombre_completo: this.data.data.nombre_completo,
        fecha_nacimiento: this.data.data.fecha_nacimiento,
        telefono: this.data.data.telefono ?? '',
        username: '',
        password: '',
      });
    }
  }
}
