import { signal } from '@angular/core';
import { ActivatedRouteSnapshot, provideRouter, Router, RouterStateSnapshot, UrlTree } from '@angular/router';
import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { AuthService } from '../../services/auth.service';
import { Roles } from '../../models/roles';
import { User } from '../../models/user-model';
import { authGuard } from './auth-guard';

describe('authGuard', () => {
  const user = signal(new User({ id: '1', username: 'test', rol_id: Roles.Medico }));
  const authService = {
    isLoggedIn: vi.fn(() => true),
    loggout: vi.fn(),
    userActualS: user
  };
  let router: Router;

  beforeEach(() => {
    authService.isLoggedIn.mockReturnValue(true);
    authService.loggout.mockClear();
    user.set(new User({ id: '1', username: 'test', rol_id: Roles.Medico }));
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: authService }
      ]
    });
    router = TestBed.inject(Router);
  });

  function activate(roles?: number[]) {
    const route = { data: roles ? { roles } : {} } as ActivatedRouteSnapshot;
    const state = { url: '/protected' } as RouterStateSnapshot;
    return TestBed.runInInjectionContext(() => authGuard(route, state));
  }

  it('rejects a logged-in user whose role is not permitted', () => {
    const result = activate([Roles.Admin]);

    expect(result instanceof UrlTree).toBe(true);
    expect(router.serializeUrl(result as UrlTree)).toBe('/403');
  });

  it('allows a logged-in user whose role is permitted', () => {
    expect(activate([Roles.Medico, Roles.Paciente])).toBe(true);
  });

  it('rejects an inactive session', () => {
    authService.isLoggedIn.mockReturnValue(false);

    expect(activate([Roles.Medico])).toBe(false);
    expect(authService.loggout).toHaveBeenCalledOnce();
  });
});
