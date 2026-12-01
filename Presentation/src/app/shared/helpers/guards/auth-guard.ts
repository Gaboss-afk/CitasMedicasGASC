import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../../services/auth.service';

export const authGuard: CanActivateFn = (route, state) => {
  const authService = inject(AuthService);
  const router = inject(Router);

  if (!authService.isLoggedIn()) {
    // avisa al backend si había token, limpia la sesión y navega a /login
    authService.loggout();
    return false;
  }

  const allowedRoles = route.data['roles'];
  if (Array.isArray(allowedRoles)) {
    const roleId = authService.userActualS().rol_id;
    if (!Number.isInteger(roleId) || !allowedRoles.includes(roleId)) {
      return router.createUrlTree(['/403']);
    }
  }

  return true;
};
