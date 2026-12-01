import { signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialog, MatDialogRef } from '@angular/material/dialog';
import { of } from 'rxjs';
import { vi } from 'vitest';

import { AuthService } from '../../shared/services/auth.service';
import { CitasService } from '../../shared/services/citas-service';
import { CitaModel, CitasRespuesta } from '../../shared/models/cita-model';
import { PrintService } from '../../shared/services/print.service';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { CitasComponent } from './citas-component';

function crearCitasServiceFalso() {
  return {
    citas: {
      value: signal<CitasRespuesta | undefined>(undefined),
      error: signal<unknown>(undefined),
      isLoading: signal(false),
    },
    filtrar: vi.fn(),
    misCitas: vi.fn(),
    recargar: vi.fn(),
    crear: vi.fn(),
    actualizar: vi.fn(),
    cancelar: vi.fn(() => of({})),
    actualizarEstado: vi.fn(),
    eliminar: vi.fn(),
  };
}

describe('CitasComponent', () => {
  let component: CitasComponent;
  let fixture: ComponentFixture<CitasComponent>;
  let servicio: ReturnType<typeof crearCitasServiceFalso>;
  let abrirDialogo: ReturnType<typeof vi.spyOn>;

  const cita: CitaModel = {
    id: 12,
    paciente_id: 3,
    medico_id: 2,
    fecha_hora: '2027-01-15 10:30:00',
    estado: 'Programada',
    motivo: 'Consulta',
    paciente_nombre: 'Paciente Demo',
    medico_nombre: 'Médica Demo',
  };

  beforeEach(async () => {
    servicio = crearCitasServiceFalso();
    await TestBed.configureTestingModule({
      imports: [CitasComponent],
      providers: [
        { provide: AuthService, useValue: { userActualS: signal({ id: '3', username: 'demo', rol_id: 3 }) } },
        { provide: CitasService, useValue: servicio },
        { provide: PrintService, useValue: { print: vi.fn() } },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(CitasComponent);
    component = fixture.componentInstance;
    abrirDialogo = vi.spyOn(fixture.debugElement.injector.get(MatDialog), 'open')
      .mockReturnValue({ afterClosed: () => of(true) } as unknown as MatDialogRef<unknown>);
    fixture.detectChanges();
  });

  afterEach(() => vi.restoreAllMocks());

  it('se crea el componente y carga las citas propias del paciente', () => {
    expect(component).toBeTruthy();
    expect(servicio.misCitas).toHaveBeenCalledTimes(1);
    expect(servicio.filtrar).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('[aria-label="Crear cita"]')).toBeNull();
  });

  it('muestra las citas y permite al paciente solicitar la cancelación confirmada', () => {
    servicio.citas.value.set({ data: [cita] });
    fixture.detectChanges();

    expect((fixture.nativeElement as HTMLElement).textContent).toContain('Médica Demo');
    expect((fixture.nativeElement as HTMLElement).textContent).toContain('Paciente Demo');

    component.cancelar(cita);

    expect(abrirDialogo).toHaveBeenCalledWith(
      DialogoGeneral,
      expect.objectContaining({ data: expect.objectContaining({ textoAceptar: 'Cancelar cita' }) }),
    );
    expect(servicio.cancelar).toHaveBeenCalledWith(cita.id);
    expect(servicio.recargar).toHaveBeenCalledTimes(1);
  });
});
