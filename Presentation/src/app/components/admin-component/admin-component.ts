import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { FormField, form } from '@angular/forms/signals';
import { MatButtonModule } from '@angular/material/button';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatCardModule } from '@angular/material/card';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatTableModule } from '@angular/material/table';
import { AdministradorModel } from '../../shared/models/administrador-model';
import { AdministradorService } from '../../shared/services/administrador-service';
import { PrintService } from '../../shared/services/print.service';

type FilterForm = {
  nombre: string;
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
  selector: 'app-admin-component',
  styleUrl: './admin-component.css',
  templateUrl: './admin-component.html',
})
export class AdminComponent implements OnInit {
  private readonly srvPrint = inject(PrintService);
  readonly srvAdministrador = inject(AdministradorService);

  private readonly filtro = { nombre: '' };
  private readonly objFilter = signal<FilterForm>({ nombre: '' });
  readonly frmFilter = form(this.objFilter, (schema) => {
    schema.nombre;
  });

  readonly dataSource = signal<AdministradorModel[]>([]);
  readonly displayedColumns = ['id', 'nombre_completo', 'username'];
  readonly opcionesPagina = [5, 10, 20];
  readonly pageIndex = signal(0);
  readonly pageSize = signal(5);
  readonly totalAdministradores = computed(
    () => this.srvAdministrador.administradores.value()?.pagination?.total ?? 0
  );
  readonly panelFilterState = signal(false);

  constructor() {
    effect(() => {
      const respuesta = this.srvAdministrador.administradores.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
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

}
