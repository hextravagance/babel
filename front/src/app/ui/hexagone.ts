import { Component, input } from '@angular/core';

/** Le motif de la bibliothèque : un hexagone de galerie, quatre murs de livres et deux passages. */
@Component({
  selector: 'babel-hexagone',
  template: `
    <svg [attr.width]="taille()" [attr.height]="taille()" viewBox="0 0 32 32" aria-hidden="true">
      <polygon
        points="16,2 28,9 28,23 16,30 4,23 4,9"
        fill="none"
        stroke="var(--or)"
        stroke-width="1.6"
      />
      <polygon
        points="16,7 23.5,11.5 23.5,20.5 16,25 8.5,20.5 8.5,11.5"
        fill="var(--or-pale)"
        stroke="var(--or)"
        stroke-width="0.8"
        opacity="0.9"
      />
      <g stroke="var(--or)" stroke-width="1.2" stroke-linecap="round">
        <line x1="12.5" y1="13" x2="12.5" y2="19" />
        <line x1="14.8" y1="12" x2="14.8" y2="20" />
        <line x1="17.2" y1="12" x2="17.2" y2="20" />
        <line x1="19.5" y1="13" x2="19.5" y2="19" />
      </g>
    </svg>
  `,
  styles: ':host { display: inline-flex; }',
})
export class Hexagone {
  readonly taille = input(28);
}
