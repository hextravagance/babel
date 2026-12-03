import { Injectable, inject, signal } from '@angular/core';
import { Api } from './api';
import { Infos } from './modeles';

/** La configuration de la bibliothèque (GET /app/infos), lue une fois au démarrage. */
@Injectable({ providedIn: 'root' })
export class BibliothequeLocale {
  private readonly api = inject(Api);

  readonly infos = signal<Infos | null>(null);
  readonly injoignable = signal(false);

  charger(): void {
    this.api.infos().subscribe({
      next: (infos) => {
        this.infos.set(infos);
        this.injoignable.set(false);
      },
      error: () => this.injoignable.set(true),
    });
  }
}
