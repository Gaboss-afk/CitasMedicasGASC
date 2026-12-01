import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MatDialog } from '@angular/material/dialog';
import { PacienteService } from '../../shared/services/paciente-service';
import { PrintService } from '../../shared/services/print.service';
import { PacienteComponent } from './paciente-component';

describe('PacienteComponent', () => {
  let component: PacienteComponent;
  let fixture: ComponentFixture<PacienteComponent>;

  beforeEach(async () => {
    const resource = {
      value: () => undefined,
      isLoading: () => false,
      status: () => 'idle',
      reload: () => undefined,
    };

    await TestBed.configureTestingModule({
      imports: [PacienteComponent],
      providers: [
        {
          provide: PacienteService,
          useValue: {
            pacientes: resource,
            pacientePorId: resource,
            filtrar: () => undefined,
            paginar: () => undefined,
            buscarPorId: () => undefined,
            guardar: () => undefined,
            eliminar: () => undefined,
            listar: () => undefined,
          },
        },
        { provide: PrintService, useValue: { print: () => undefined } },
        { provide: MatDialog, useValue: { open: () => ({ afterClosed: () => ({ subscribe: () => undefined }) }) } },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(PacienteComponent);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
