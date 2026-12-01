import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { FormField, form } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatTableModule } from '@angular/material/table';
import { AdministradorInput, AdministradorModel } from '../../shared/models/administrador-model';
import { AdministradorService } from '../../shared/services/administrador-service';
import { PrintService } from '../../shared/services/print.service';
import { UsuarioService } from '../../shared/services/usuario-service';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmAdministrador } from '../forms/frm-administrador/frm-administrador';
import { FrmResetPassword } from '../forms/frm-reset-password/frm-reset-password';

type FilterForm = {
  nombre: string;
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
  selector: 'app-admin-component',
  styleUrl: './admin-component.css',
  templateUrl: './admin-component.html',
})
export class AdminComponent implements OnInit {
  private readonly srvPrint = inject(PrintService);
  readonly srvAdministrador = inject(AdministradorService);
  private readonly srvUsuario = inject(UsuarioService);
  private readonly dialog = inject(MatDialog);

  private readonly filtro = { nombre: '' };
  private readonly objFilter = signal<FilterForm>({ nombre: '' });
  readonly frmFilter = form(this.objFilter, (schema) => {
    schema.nombre;
  });

  readonly dataSource = signal<AdministradorModel[]>([]);
  readonly displayedColumns = ['id', 'nombre_completo', 'username', 'botonera'];
  readonly opcionesPagina = [5, 10, 20];
  readonly pageIndex = signal(0);
  readonly pageSize = signal(5);
  readonly totalAdministradores = computed(
    () => this.srvAdministrador.administradores.value()?.pagination?.total ?? 0
  );
  readonly panelFilterState = signal(false);
  private readonly buscarID = signal<number | null>(null);

  constructor() {
    effect(() => {
      const respuesta = this.srvAdministrador.administradores.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
      }
    });

    effect(() => {
      const id = this.buscarID();
      const respuesta = this.srvAdministrador.administradorPorId;
      if (id === null) {
        return;
      }

      if (respuesta.status() === 'resolved') {
        const administrador = respuesta.value()?.data;
        if (administrador?.id !== id) {
          return;
        }
        if (administrador !== null && administrador !== undefined) {
          this.mostrarDialogo('Editar Administrativo', administrador, id);
        } else {
          this.alertar('error', 'No se encontró el administrativo solicitado.', 'Aceptar');
        }
      } else if (respuesta.status() === 'error') {
        this.alertar('error', 'No se pudo cargar el administrativo.', 'Aceptar');
      }
    });
  }

  ngOnInit(): void {
    this.filtrarAdministradores();
  }

  private resetearFiltro(): void {
    this.filtro.nombre = '';
    this.objFilter.set({ nombre: '' });
    this.filtrarAdministradores();
  }

  private filtrarAdministradores(): void {
    this.pageIndex.set(0);
    this.srvAdministrador.filtrar({ nombre: this.filtro.nombre });
  }

  onFilterChange(): void {
    this.filtro.nombre = this.objFilter().nombre;
    this.filtrarAdministradores();
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvAdministrador.paginar(evento.pageIndex * evento.pageSize, evento.pageSize);
  }

  onCreate(): void {
    this.mostrarDialogo('Nuevo Administrativo');
  }

  onEdit(id: number): void {
    if (this.buscarID() === id) {
      this.srvAdministrador.administradorPorId.reload();
    }
    this.buscarID.set(id);
    this.srvAdministrador.buscarPorId(id);
  }

  onResetPassw(administrador: AdministradorModel): void {
    const usuarioId = administrador.usuario_id;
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
      data: { title: 'Resetear contraseña del administrativo' },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((temporaryPassword) => {
      if (typeof temporaryPassword !== 'string') {
        return;
      }

      this.srvUsuario.resetPassword(usuarioId, temporaryPassword).subscribe({
        next: () => this.alertar('check', 'La contraseña del administrativo se reseteó correctamente.', 'Aceptar'),
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  onDelete(administrador: AdministradorModel): void {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'warning',
        texto: `¿Desea eliminar al administrativo ${administrador.nombre_completo}?`,
        textoAceptar: 'Eliminar',
        textoCancelar: 'Cancelar',
      },
    });

    dialogRef.afterClosed().subscribe((confirmado: boolean) => {
      if (confirmado !== true || administrador.id === undefined) {
        return;
      }

      this.srvAdministrador.eliminar(administrador.id).subscribe({
        next: () => {
          this.filtrarAdministradores();
          this.alertar('check', 'Administrativo eliminado exitosamente.', 'Aceptar');
        },
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  mostrarDialogo(titulo: string, datos?: AdministradorModel, id?: number): void {
    const dialogRef = this.dialog.open<
      FrmAdministrador,
      { title: string; data?: AdministradorModel },
      AdministradorInput | false | undefined
    >(FrmAdministrador, {
      width: '50vw',
      maxWidth: '35rem',
      data: { title: titulo, data: datos },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((administrador) => {
      if (administrador === undefined || administrador === false) {
        return;
      }

      this.srvAdministrador.guardar(administrador, id).subscribe({
        next: () => {
          this.filtrarAdministradores();
          this.alertar(
            'check',
            id === undefined ? 'Administrativo creado exitosamente.' : 'Administrativo actualizado exitosamente.',
            'Aceptar'
          );
        },
        error: (error: unknown) => this.alertar('error', this.mensajeError(error), 'Aceptar'),
      });
    });
  }

  onPrint(): void {
    const columnas = ['Id', 'Nombre completo', 'Usuario'];
    const filas = this.dataSource().map((administrador) => [
      administrador.id?.toString() ?? '',
      administrador.nombre_completo,
      administrador.username,
    ]);
    this.srvPrint.print(columnas, filas, 'Catálogo de administrativos');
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
