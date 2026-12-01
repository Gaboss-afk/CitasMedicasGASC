import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { FormField, form } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatTableModule } from '@angular/material/table';
import { PacienteInput, PacienteModel } from '../../shared/models/paciente-model';
import { PacienteService } from '../../shared/services/paciente-service';
import { PrintService } from '../../shared/services/print.service';
import { UsuarioService } from '../../shared/services/usuario-service';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmPaciente } from '../forms/frm-paciente/frm-paciente';
import { FrmResetPassword } from '../forms/frm-reset-password/frm-reset-password';

type FilterForm = {
  nombre: string;
  cedula: string;
};

@Component({
  imports: [
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatTableModule,
    MatDialogModule,
    MatExpansionModule,
    MatFormFieldModule,
    MatInputModule,
    FormField,
    MatPaginatorModule,
  ],
  selector: 'app-paciente-component',
  styleUrl: './paciente-component.css',
  templateUrl: './paciente-component.html',
})
export class PacienteComponent implements OnInit {
  readonly srvPaciente = inject(PacienteService);
  private readonly srvUsuario = inject(UsuarioService);
  private readonly srvPrint = inject(PrintService);
  private readonly dialog = inject(MatDialog);

  private readonly filtro = { nombre: '', cedula: '' };
  private readonly objFilter = signal<FilterForm>({ nombre: '', cedula: '' });
  readonly frmFilter = form(this.objFilter, (schema) => {
    schema.nombre;
    schema.cedula;
  });

  readonly dataSource = signal<PacienteModel[]>([]);
  readonly displayedColumns = ['id', 'cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono', 'botonera'];
  readonly opcionesPagina = [5, 10, 20];
  readonly pageIndex = signal(0);
  readonly pageSize = signal(5);
  readonly totalPacientes = computed(() => this.srvPaciente.pacientes.value()?.pagination?.total ?? 0);
  readonly panelFilterState = signal(false);
  private readonly buscarID = signal<number | null>(null);
  private readonly infoOnly = signal(false);

  constructor() {
    effect(() => {
      const respuesta = this.srvPaciente.pacientes.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
      }
    });

    effect(() => {
      const id = this.buscarID();
      const respuesta = this.srvPaciente.pacientePorId;
      if (id === null) {
        return;
      }

      if (respuesta.status() === 'resolved') {
        const paciente = respuesta.value()?.data;
        if (paciente?.id !== id) {
          return;
        }
        this.mostrarDialogo(
          this.infoOnly() ? 'Detalle del Paciente' : 'Editar Paciente',
          paciente,
          this.infoOnly(),
          id
        );
      } else if (respuesta.status() === 'error') {
        this.alertar('error', 'No se pudo cargar el paciente solicitado.', 'Aceptar');
      }
    });
  }

  ngOnInit(): void {
    this.filtrarPacientes();
  }

  private resetearFiltro(): void {
    this.filtro.nombre = '';
    this.filtro.cedula = '';
    this.objFilter.set({ nombre: '', cedula: '' });
    this.filtrarPacientes();
  }

  private filtrarPacientes(): void {
    this.pageIndex.set(0);
    this.srvPaciente.filtrar({ ...this.filtro });
  }

  onFilterChange(): void {
    this.filtro.nombre = this.objFilter().nombre;
    this.filtro.cedula = this.objFilter().cedula;
    this.filtrarPacientes();
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvPaciente.paginar(evento.pageIndex * evento.pageSize, evento.pageSize);
  }

  onCreate(): void {
    this.mostrarDialogo('Nuevo Paciente');
  }

  onInfo(id: number): void {
    this.buscar(id, true);
  }

  onEdit(id: number): void {
    this.buscar(id, false);
  }

  onResetPassw(paciente: PacienteModel): void {
    const usuarioId = paciente.usuario_id;
    if (usuarioId === undefined) {
      this.alertar('error', 'No se encontró la cuenta de usuario asociada.', 'Aceptar');
      return;
    }

    const dialogRef = this.dialog.open<
      FrmResetPassword,
      { title: string },
      string | false | undefined
    >(FrmResetPassword, {
      width: '30vw',
      maxWidth: '20rem',
      data: { title: 'Resetear contraseña del paciente' },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((temporaryPassword) => {
      if (typeof temporaryPassword !== 'string') {
        return;
      }

      this.srvUsuario.resetPassword(usuarioId, temporaryPassword).subscribe({
        next: () => this.alertar('check', 'La contraseña del paciente se reseteó correctamente.', 'Aceptar'),
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  private buscar(id: number, infoOnly: boolean): void {
    this.infoOnly.set(infoOnly);
    if (this.buscarID() === id) {
      this.srvPaciente.pacientePorId.reload();
    }
    this.buscarID.set(id);
    this.srvPaciente.buscarPorId(id);
  }

  onDelete(paciente: PacienteModel): void {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'warning',
        texto: `¿Desea eliminar al paciente ${paciente.nombre_completo}?`,
        textoAceptar: 'Eliminar',
        textoCancelar: 'Cancelar',
      },
    });

    dialogRef.afterClosed().subscribe((confirmado: boolean) => {
      if (confirmado !== true) {
        return;
      }

      this.srvPaciente.eliminar(paciente.id).subscribe({
        next: () => {
          this.resetearFiltro();
          this.alertar('check', 'Paciente eliminado exitosamente.', 'Aceptar');
        },
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  mostrarDialogo(titulo: string, datos?: PacienteModel, info = false, id?: number): void {
    const dialogRef = this.dialog.open<
      FrmPaciente,
      { title: string; data?: PacienteModel; info?: boolean },
      PacienteInput | false | undefined
    >(FrmPaciente, {
      width: '50vw',
      maxWidth: '35rem',
      data: { title: titulo, data: datos, info },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((paciente) => {
      if (paciente === undefined || paciente === false || info) {
        return;
      }

      this.srvPaciente.guardar(paciente, id).subscribe({
        next: () => {
          this.resetearFiltro();
          this.alertar(
            'check',
            id === undefined ? 'Paciente creado exitosamente.' : 'Paciente actualizado exitosamente.',
            'Aceptar'
          );
        },
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  onPrint(): void {
    const columnas = ['Id', 'Cédula', 'Nombre completo', 'Fecha de nacimiento', 'Teléfono'];
    const filas = this.dataSource().map((paciente) => [
      paciente.id.toString(),
      paciente.cedula,
      paciente.nombre_completo,
      paciente.fecha_nacimiento,
      paciente.telefono ?? '',
    ]);
    this.srvPrint.print(columnas, filas, 'Catálogo de pacientes');
  }

  onFilterClose(): void {
    this.resetearFiltro();
    this.panelFilterState.set(false);
  }

  toggleFilterPanel(): void {
    this.panelFilterState.update((isOpen) => !isOpen);
  }

  private alertar(icono: string, mensaje: string, textoAceptar: string): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: { icono, texto: mensaje, textoAceptar },
    });
  }

  private mensajeError(error: unknown): string {
    if (error instanceof HttpErrorResponse) {
      const respuesta = error.error as {
        error?: string;
        errors?: Record<string, string>;
      } | null;
      return respuesta?.error
        ?? (respuesta?.errors ? Object.values(respuesta.errors)[0] : undefined)
        ?? `No se pudo completar la operación (HTTP ${error.status}).`;
    }

    return 'No se pudo completar la operación.';
  }
}
