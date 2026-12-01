import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { FormField, form } from '@angular/forms/signals';
import { forkJoin, Observable } from 'rxjs';

import { AuthService } from '../../shared/services/auth.service';
import { CitasService } from '../../shared/services/citas-service';
import { CitaEstado, CitaInput, CitaModel, CitasFiltro } from '../../shared/models/cita-model';
import { MedicoModel } from '../../shared/models/medico-model';
import { PacienteModel } from '../../shared/models/paciente-model';
import { MedicoService } from '../../shared/services/medico-service';
import { PacienteService } from '../../shared/services/paciente-service';
import { PrintService } from '../../shared/services/print.service';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmCita } from '../forms/frm-cita/frm-cita';

interface FiltroCitasForm {
  estado: '' | CitaEstado;
  medico_id: number | null;
  paciente_id: number | null;
  fecha_inicio: string;
  fecha_fin: string;
}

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
    MatSelectModule,
    MatPaginatorModule,
    FormField,
  ],
  selector: 'app-citas-component',
  styleUrl: './citas-component.css',
  templateUrl: './citas-component.html',
})
export class CitasComponent implements OnInit {
  private readonly authService = inject(AuthService);
  private readonly medicoService = inject(MedicoService);
  private readonly pacienteService = inject(PacienteService);
  private readonly dialog = inject(MatDialog);
  private readonly printService = inject(PrintService);

  readonly srvCitas = inject(CitasService);
  readonly rolId = computed(() => this.authService.userActualS().rol_id);
  readonly esAdmin = computed(() => this.rolId() === 1);
  readonly esMedico = computed(() => this.rolId() === 2);
  readonly esPaciente = computed(() => this.rolId() === 3);

  readonly columnas = ['id', 'fecha_hora', 'medico_nombre', 'paciente_nombre', 'motivo', 'estado', 'acciones'];
  readonly citas = signal<CitaModel[]>([]);
  readonly medicos = signal<MedicoModel[]>([]);
  readonly pacientes = signal<PacienteModel[]>([]);
  readonly totalCitas = computed(() => this.srvCitas.citas.value()?.pagination?.total ?? this.citas().length);
  readonly opcionesPagina = [5, 10, 20];
  readonly pageIndex = signal(0);
  readonly pageSize = signal(5);
  readonly panelFiltroAbierto = signal(false);
  readonly cargandoCatalogos = signal(false);
  readonly errorCatalogos = signal<string | null>(null);
  readonly errorCarga = computed(() => {
    const error = this.srvCitas.citas.error();
    return error === undefined || error === null ? null : this.mensajeError(error);
  });

  readonly filtroModel = signal<FiltroCitasForm>({
    estado: '',
    medico_id: null,
    paciente_id: null,
    fecha_inicio: '',
    fecha_fin: '',
  });

  readonly frmFiltro = form(this.filtroModel, (s) => {
    s.estado;
    s.medico_id;
    s.paciente_id;
    s.fecha_inicio;
    s.fecha_fin;
  });

  constructor() {
    effect(() => {
      const respuesta = this.srvCitas.citas.value();
      if (respuesta !== undefined) {
        this.citas.set(respuesta.data);
      }
    });
  }

  ngOnInit(): void {
    if (this.esAdmin()) {
      this.cargarCatalogos();
      this.aplicarFiltros();
    } else if (this.esMedico() || this.esPaciente()) {
      this.srvCitas.misCitas();
    }
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvCitas.filtrar(evento.pageIndex * evento.pageSize, evento.pageSize, this.obtenerFiltros());
  }

  aplicarFiltros(): void {
    this.pageIndex.set(0);
    this.srvCitas.filtrar(0, this.pageSize(), this.obtenerFiltros());
  }

  limpiarFiltros(): void {
    this.filtroModel.set({
      estado: '',
      medico_id: null,
      paciente_id: null,
      fecha_inicio: '',
      fecha_fin: '',
    });
    this.aplicarFiltros();
  }

  onFilterChange(): void {
    this.aplicarFiltros();
  }

  onFilterClose(): void {
    this.limpiarFiltros();
    this.panelFiltroAbierto.set(false);
  }

  onPrint(): void {
    const columnHeaders = ['Id', 'Fecha y hora', 'Médico', 'Paciente', 'Motivo', 'Estado'];
    const rows = this.citas().map((cita) => [
      cita.id.toString(),
      cita.fecha_hora,
      cita.medico_nombre ?? '',
      cita.paciente_nombre ?? '',
      cita.motivo ?? '',
      cita.estado,
    ]);

    this.printService.print(columnHeaders, rows, 'Catálogo de Citas');
  }

  abrirFormulario(cita?: CitaModel): void {
    const ref = this.dialog.open<
      FrmCita,
      { title: string; cita?: CitaModel },
      CitaInput | false | undefined
    >(FrmCita, {
      width: '42rem',
      maxWidth: '95vw',
      disableClose: true,
      data: {
        title: cita ? 'Editar cita' : 'Nueva cita',
        cita,
      },
    });

    ref.afterClosed().subscribe((datos) => {
      if (datos === undefined || datos === false) {
        return;
      }

      const operacion = cita
        ? this.srvCitas.actualizar(cita.id, datos)
        : this.srvCitas.crear(datos);
      this.ejecutar(operacion);
    });
  }

  cancelar(cita: CitaModel): void {
    this.confirmar(
      '¿Desea cancelar esta cita?',
      'Cancelar cita',
      () => this.ejecutar(this.srvCitas.cancelar(cita.id)),
    );
  }

  marcarCompletada(cita: CitaModel): void {
    this.ejecutar(this.srvCitas.actualizarEstado(cita.id, 'Completada'));
  }

  eliminar(cita: CitaModel): void {
    this.confirmar(
      '¿Desea eliminar esta cita cancelada? Esta acción no se puede deshacer.',
      'Eliminar cita',
      () => this.ejecutar(this.srvCitas.eliminar(cita.id)),
    );
  }

  toggleFiltro(): void {
    this.panelFiltroAbierto.update((abierto) => !abierto);
  }

  private cargarCatalogos(): void {
    this.cargandoCatalogos.set(true);
    forkJoin({
      medicos: this.medicoService.listar(),
      pacientes: this.pacienteService.listar(),
    }).subscribe({
      next: ({ medicos, pacientes }) => {
        this.medicos.set(medicos.data);
        this.pacientes.set(pacientes.data);
        this.cargandoCatalogos.set(false);
      },
      error: (error: unknown) => {
        this.errorCatalogos.set(this.mensajeError(error));
        this.cargandoCatalogos.set(false);
      },
    });
  }

  private obtenerFiltros(): CitasFiltro {
    const value = this.filtroModel();
    const filtros: CitasFiltro = {};
    if (value.estado !== '') {
      filtros.estado = value.estado;
    }
    if (value.medico_id !== null) {
      filtros.medico_id = value.medico_id;
    }
    if (value.paciente_id !== null) {
      filtros.paciente_id = value.paciente_id;
    }
    if (value.fecha_inicio !== '') {
      filtros.fecha_inicio = value.fecha_inicio;
    }
    if (value.fecha_fin !== '') {
      filtros.fecha_fin = value.fecha_fin;
    }
    return filtros;
  }

  private confirmar(mensaje: string, textoAceptar: string, accion: () => void): void {
    this.dialog.open(DialogoGeneral, {
      width: '30rem',
      maxWidth: '90vw',
      data: {
        icono: 'warning',
        texto: mensaje,
        textoAceptar,
        textoCancelar: 'Volver',
      },
    }).afterClosed().subscribe((confirmado: unknown) => {
      if (confirmado === true) {
        accion();
      }
    });
  }

  private ejecutar(operacion: Observable<unknown>): void {
    operacion.subscribe({
      next: () => this.srvCitas.recargar(),
      error: (error: unknown) => this.mostrarError(error),
    });
  }

  private mostrarError(error: unknown): void {
    this.dialog.open(DialogoGeneral, {
      width: '32rem',
      maxWidth: '90vw',
      data: {
        icono: 'error',
        texto: this.mensajeError(error),
        textoAceptar: 'Cerrar',
      },
    });
  }

  private mensajeError(error: unknown): string {
    const status = error instanceof HttpErrorResponse ? error.status : 0;
    const payload = error instanceof HttpErrorResponse ? error.error : error;
    let mensaje = '';

    if (typeof payload === 'string') {
      mensaje = payload;
    } else if (typeof payload === 'object' && payload !== null) {
      if ('error' in payload && typeof payload.error === 'string') {
        mensaje = payload.error;
      } else if ('errors' in payload && typeof payload.errors === 'object' && payload.errors !== null) {
        mensaje = Object.entries(payload.errors)
          .map(([campo, detalle]) => `${campo}: ${String(detalle)}`)
          .join('\n');
      }
    }

    if (mensaje === '') {
      mensaje = 'No se pudo completar la operación. Intente nuevamente.';
    }
    return status > 0 ? `HTTP ${status}: ${mensaje}` : mensaje;
  }
}
