import { ApplicationRef } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';

import { CitaInput, CitaModel, CitasRespuesta } from '../models/cita-model';
import { environment } from '../../../environments/environment';
import { CitasService } from './citas-service';

const API = environment.servidor;

describe('CitasService', () => {
  let service: CitasService;
  let httpTesting: HttpTestingController;

  const cita: CitaModel = {
    id: 8,
    paciente_id: 3,
    medico_id: 2,
    fecha_hora: '2027-01-15 10:30:00',
    estado: 'Programada',
    motivo: 'Consulta',
    paciente_nombre: 'Paciente Demo',
    medico_nombre: 'Médica Demo',
  };
  const respuesta: CitasRespuesta = {
    data: [cita],
    pagination: { offset: 0, limit: 5, total: 1 },
  };
  const input: CitaInput = {
    paciente_id: 3,
    medico_id: 2,
    fecha_hora: '2027-01-15 10:30:00',
    motivo: 'Consulta',
  };

  const estabilizar = () => TestBed.inject(ApplicationRef).whenStable();

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(CitasService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => httpTesting.verify());

  it('se crea el servicio', () => {
    expect(service).toBeTruthy();
  });

  it('filtra las citas paginadas y expone la respuesta', async () => {
    service.filtrar(5, 5, {
      estado: 'Programada',
      medico_id: 2,
      paciente_id: 3,
      fecha_inicio: '2027-01-15',
      fecha_fin: '2027-01-16',
    });
    TestBed.tick();

    const request = httpTesting.expectOne((req) => req.url === `${API}/citas/filter/5/5`);
    expect(request.request.method).toBe('GET');
    expect(request.request.params.get('estado')).toBe('Programada');
    expect(request.request.params.get('medico_id')).toBe('2');
    expect(request.request.params.get('paciente_id')).toBe('3');
    expect(request.request.params.get('fecha_inicio')).toBe('2027-01-15');
    expect(request.request.params.get('fecha_fin')).toBe('2027-01-16');
    request.flush(respuesta);
    await estabilizar();

    expect(service.citas.value()).toEqual(respuesta);
  });

  it('obtiene las citas del usuario autenticado', () => {
    service.misCitas();
    TestBed.tick();

    const request = httpTesting.expectOne(`${API}/citas/mis-citas`);
    expect(request.request.method).toBe('GET');
    request.flush({ data: [cita] });
  });

  it('usa los endpoints requeridos para las operaciones de citas', () => {
    service.crear(input).subscribe();
    httpTesting.expectOne((req) => req.url === `${API}/citas` && req.method === 'POST').flush({});

    service.actualizar(8, input).subscribe();
    httpTesting.expectOne((req) => req.url === `${API}/citas/8` && req.method === 'PUT').flush({});

    service.cancelar(8).subscribe();
    httpTesting.expectOne((req) => req.url === `${API}/citas/cancel/8` && req.method === 'PATCH').flush({});

    service.actualizarEstado(8, 'Completada').subscribe();
    const stateRequest = httpTesting.expectOne(`${API}/citas/estado/8`);
    expect(stateRequest.request.method).toBe('PATCH');
    expect(stateRequest.request.body).toEqual({ estado: 'Completada' });
    stateRequest.flush({});

    service.eliminar(8).subscribe();
    httpTesting.expectOne((req) => req.url === `${API}/citas/8` && req.method === 'DELETE').flush({});
  });
});
