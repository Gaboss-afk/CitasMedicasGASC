import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import {
  form,
  FormField,
  FormRoot,
  maxLength,
  required,
  RootFieldContext,
  SchemaPath,
  validate,
} from '@angular/forms/signals';
import { forkJoin } from 'rxjs';

import { CitaInput, CitaModel } from '../../../shared/models/cita-model';
import { MedicoModel } from '../../../shared/models/medico-model';
import { PacienteModel } from '../../../shared/models/paciente-model';
import { MedicoService } from '../../../shared/services/medico-service';
import { PacienteService } from '../../../shared/services/paciente-service';

interface CitaDialogData {
  title: string;
  cita?: CitaModel;
}

interface CitaFormModel {
  paciente_id: number | null;
  medico_id: number | null;
  fecha: string;
  hora: string;
  motivo: string;
}

function fechaHoraFutura(field: SchemaPath<CitaFormModel>): void {
  validate(field, (context: RootFieldContext<CitaFormModel>): { kind: string; message: string } | null => {
    const { fecha, hora } = context.value();
    if (!fecha || !hora) {
      return null;
    }

    const dateTime = combinarFechaHora(fecha, hora);
    return dateTime !== null && dateTime.getTime() > Date.now()
      ? null
      : { kind: 'future', message: 'La fecha y hora deben ser futuras y válidas.' };
  });
}

function combinarFechaHora(fecha: string, hora: string): Date | null {
  const partesFecha = /^(\d{4})-(\d{2})-(\d{2})$/.exec(fecha);
  const partesHora = /^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/.exec(hora);
  if (!partesFecha || !partesHora) {
    return null;
  }

  const anio = Number(partesFecha[1]);
  const mes = Number(partesFecha[2]);
  const dia = Number(partesFecha[3]);
  const resultado = new Date(
    anio,
    mes - 1,
    dia,
    Number(partesHora[1]),
    Number(partesHora[2]),
    Number(partesHora[3] ?? 0),
  );
  return Number.isFinite(resultado.getTime())
    && resultado.getFullYear() === anio
    && resultado.getMonth() === mes - 1
    && resultado.getDate() === dia
    ? resultado
    : null;
}

function fechaLocalTexto(date: Date): string {
  return [
    String(date.getFullYear()).padStart(4, '0'),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
  ].join('-');
}

function fechaHoraInicial(): { fecha: string; hora: string } {
  const date = new Date(Date.now() + 60 * 60 * 1000);
  date.setSeconds(0, 0);

  return {
    fecha: fechaLocalTexto(date),
    hora: `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}:00`,
  };
}

function separarFechaHora(fechaHora: string): { fecha: string; hora: string } | null {
  const partes = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})$/.exec(fechaHora);
  if (!partes) {
    return null;
  }

  const [, anio, mes, dia, hora] = partes;
  const fecha = `${anio}-${mes}-${dia}`;
  if (combinarFechaHora(fecha, hora) === null) {
    return null;
  }

  return { fecha, hora };
}

function serializarFechaHora(fecha: string, hora: string): string | null {
  if (combinarFechaHora(fecha, hora) === null) {
    return null;
  }

  const horaTexto = hora.length === 5 ? `${hora}:00` : hora;
  return `${fecha} ${horaTexto}`;
}

@Component({
  imports: [
    MatDialogModule,
    MatDividerModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    FormRoot,
    FormField,
  ],
  selector: 'app-frm-cita',
  styleUrl: './frm-cita.css',
  templateUrl: './frm-cita.html',
})
export class FrmCita implements OnInit {
  private readonly dialogRef = inject(MatDialogRef<FrmCita, CitaInput | false | undefined>);
  private readonly data = inject<CitaDialogData>(MAT_DIALOG_DATA);
  private readonly medicoService = inject(MedicoService);
  private readonly pacienteService = inject(PacienteService);

  readonly titulo = this.data.title;
  readonly medicos = signal<MedicoModel[]>([]);
  readonly pacientes = signal<PacienteModel[]>([]);
  readonly cargandoOpciones = signal(true);
  readonly errorOpciones = signal<string | null>(null);
  readonly editando = this.data.cita !== undefined;
  readonly hoy = fechaLocalTexto(new Date());

  readonly objCita = signal<CitaFormModel>({
    paciente_id: null,
    medico_id: null,
    ...fechaHoraInicial(),
    motivo: '',
  });

  readonly frmCita = form(this.objCita, (s) => {
    required(s.paciente_id, { message: 'Seleccione un paciente.' });
    required(s.medico_id, { message: 'Seleccione un médico.' });
    required(s.fecha, { message: 'Seleccione una fecha.' });
    required(s.hora, { message: 'Seleccione una hora.' });
    fechaHoraFutura(s);
    maxLength(s.motivo, 500, { message: 'El motivo no puede superar 500 caracteres.' });
  }, {
    submission: {
      action: async () => {
        const values = this.objCita();
        if (values.paciente_id === null || values.medico_id === null || !values.fecha) {
          return;
        }

        const dateTime = serializarFechaHora(values.fecha, values.hora);
        const scheduledAt = combinarFechaHora(values.fecha, values.hora);
        if (dateTime === null || scheduledAt === null || scheduledAt.getTime() <= Date.now()) {
          return;
        }

        this.dialogRef.close({
          paciente_id: values.paciente_id,
          medico_id: values.medico_id,
          fecha_hora: dateTime,
          motivo: values.motivo.trim() || null,
        });
      },
    },
  });

  ngOnInit(): void {
    const cita = this.data.cita;
    if (cita) {
      const citaFechaHora = separarFechaHora(cita.fecha_hora);
      if (citaFechaHora === null) {
        this.errorOpciones.set('La fecha y hora de la cita tienen un formato inválido.');
      } else {
        this.objCita.set({
          paciente_id: cita.paciente_id,
          medico_id: cita.medico_id,
          ...citaFechaHora,
          motivo: cita.motivo ?? '',
        });
      }
    }

    forkJoin({
      medicos: this.medicoService.listar(),
      pacientes: this.pacienteService.listar(),
    }).subscribe({
      next: ({ medicos, pacientes }) => {
        this.medicos.set(medicos.data);
        this.pacientes.set(pacientes.data);
        this.cargandoOpciones.set(false);
      },
      error: (error: unknown) => {
        this.errorOpciones.set(this.mensajeError(error));
        this.cargandoOpciones.set(false);
      },
    });
  }

  private mensajeError(error: unknown): string {
    if (typeof error === 'object' && error !== null && 'error' in error) {
      const payload = error.error;
      if (typeof payload === 'object' && payload !== null && 'error' in payload
        && typeof payload.error === 'string'
      ) {
        return payload.error;
      }
    }

    return 'No se pudieron cargar los pacientes y médicos.';
  }
}
