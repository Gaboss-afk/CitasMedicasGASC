import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { FormField, form } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatTableModule } from '@angular/material/table';
import { PacienteModel } from '../../shared/models/paciente-model';
import { PacienteService } from '../../shared/services/paciente-service';
import { PrintService } from '../../shared/services/print.service';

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
  private readonly srvPrint = inject(PrintService);

  private readonly filtro = { nombre: '', cedula: '' };
  private readonly objFilter = signal<FilterForm>({ nombre: '', cedula: '' });
  readonly frmFilter = form(this.objFilter, (schema) => {
    schema.nombre;
    schema.cedula;
  });

  readonly dataSource = signal<PacienteModel[]>([]);
  readonly displayedColumns = ['id', 'cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono'];
  readonly opcionesPagina = [5, 10, 20];
  readonly pageIndex = signal(0);
  readonly pageSize = signal(5);
  readonly totalPacientes = computed(() => this.srvPaciente.pacientes.value()?.pagination?.total ?? 0);
  readonly panelFilterState = signal(false);

  constructor() {
    effect(() => {
      const respuesta = this.srvPaciente.pacientes.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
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

}
