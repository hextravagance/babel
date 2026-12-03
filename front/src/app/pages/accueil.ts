import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Api } from '../core/api';
import { BibliothequeLocale } from '../core/bibliotheque';
import { abreger, lireAdresse } from '../core/adresse';
import { Mode, PagePopulaire } from '../core/modeles';
import { Hexagone } from '../ui/hexagone';

@Component({
  selector: 'babel-accueil',
  imports: [FormsModule, RouterLink, Hexagone],
  template: `
    <section class="hero">
      <div class="hero-texte">
        <p class="surtitre">Une bibliothèque du réseau Babel</p>
        <h1>{{ infos()?.nom ?? 'La Bibliothèque' }}</h1>
        <p class="accroche">
          Toutes les pages possibles de 3 200 caractères, écrites avec 29 symboles. Chacune a une
          adresse. Celle que vous cherchez existe déjà : il suffit de la trouver.
        </p>

        <form class="cherche" (ngSubmit)="chercher()">
          <input
            type="search"
            name="texte"
            [(ngModel)]="texte"
            placeholder="Écrivez une phrase : elle est quelque part sur une étagère…"
            aria-label="Texte à chercher"
            required
          />
          <button type="submit" class="bouton principal" [disabled]="!texte.trim()">
            Chercher
          </button>
        </form>
        <div class="ligne options">
          <div class="segments" role="group" aria-label="Mode de recherche">
            @for (m of modes; track m.valeur) {
              <button
                type="button"
                [class.actif]="mode() === m.valeur"
                (click)="mode.set(m.valeur)"
                [title]="m.aide"
              >
                {{ m.nom }}
              </button>
            }
          </div>
          <label class="case"
            ><input type="checkbox" [(ngModel)]="reseau" name="reseau" /> dans tout le réseau</label
          >
        </div>
      </div>

      <div class="hero-motif" aria-hidden="true">
        <babel-hexagone [taille]="220" />
      </div>
    </section>

    <section class="chiffres">
      @for (c of chiffres(); track c.nom) {
        <div class="chiffre">
          <strong>{{ c.valeur }}</strong>
          <span>{{ c.nom }}</span>
        </div>
      }
    </section>

    <section class="grille">
      <div class="carte">
        <div class="ligne">
          <h2>Pages populaires</h2>
          <span class="espace"></span>
          <span class="faible">votes et marque-pages</span>
        </div>
        @if (populaires() === null) {
          <p class="doux"><span class="chargement"></span> Chargement…</p>
        } @else if (populaires()!.length === 0) {
          <p class="vide">
            Aucune page n'a encore été distinguée. Votez pour une page en la lisant.
          </p>
        } @else {
          <ol class="liste populaires">
            @for (p of populaires(); track p.adresse; let i = $index) {
              <li>
                <span class="rang">{{ i + 1 }}</span>
                <a class="grandit mono tronque" [routerLink]="['/page', p.adresse]">{{
                  court(p.adresse)
                }}</a>
                <span class="badge or">{{ p.score > 0 ? '+' : '' }}{{ p.score }}</span>
              </li>
            }
          </ol>
        }
      </div>

      <div class="carte comment">
        <h2>Comment s'y retrouver</h2>
        <ol>
          <li>
            <strong>Une adresse</strong> dit tout : hexagone, mur (1 à 4), étagère (1 à 5), volume
            (1 à 32), page (1 à 410).
          </li>
          <li>
            <strong>Chercher</strong> un texte donne l'adresse de la page qui le contient :
            <em>exact</em> (le texte, entouré d'espaces), <em>bruit</em> (au milieu de lettres au
            hasard) ou <em>page</em> (la page entière).
          </li>
          <li>
            <strong>Dans tout le réseau</strong>, chaque bibliothèque répond avec sa propre adresse
            : chacune range les pages avec sa clé.
          </li>
          <li>
            <strong>Un compte</strong> permet de garder des marque-pages, de ranger des pages en
            collections et de les annoter.
          </li>
        </ol>
        <button type="button" class="bouton" (click)="auHasard()">Ouvrir une page au hasard</button>
      </div>
    </section>
  `,
  styles: `
    .hero {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: 2rem;
      align-items: center;
      padding: 1.5rem 0 2.5rem;
    }
    .accroche {
      font-family: var(--serif);
      font-size: 1.2rem;
      color: var(--texte-doux);
      max-width: 40rem;
    }
    .cherche {
      display: flex;
      gap: 0.5rem;
      margin-top: 1.5rem;
      max-width: 44rem;
    }
    .cherche input {
      font-size: 1.05rem;
      padding: 0.8rem 1rem;
    }
    .options {
      margin-top: 0.75rem;
      gap: 1rem;
    }
    .hero-motif {
      opacity: 0.85;
      filter: drop-shadow(0 0 40px rgba(214, 162, 74, 0.25));
    }
    .chiffres {
      display: grid;
      grid-template-columns: repeat(6, 1fr);
      border: 1px solid var(--bord-doux);
      border-radius: var(--rayon);
      overflow: hidden;
      margin-bottom: 2rem;
    }
    .chiffre {
      padding: 1rem;
      background: var(--encre-2);
      border-right: 1px solid var(--bord-doux);
    }
    .chiffre:last-child {
      border-right: 0;
    }
    .chiffre strong {
      display: block;
      font-family: var(--serif);
      font-size: 1.6rem;
      color: var(--or-vif);
    }
    .chiffre span {
      font-size: 0.8rem;
      color: var(--texte-doux);
    }
    .grille {
      display: grid;
      grid-template-columns: 1.1fr 1fr;
      gap: 1rem;
    }
    .grille .carte + .carte {
      margin-top: 0;
    }
    .rang {
      width: 1.6rem;
      color: var(--texte-faible);
      font-family: var(--serif);
    }
    .comment ol {
      padding-left: 1.2rem;
      color: var(--texte-doux);
    }
    .comment li {
      margin-bottom: 0.6rem;
    }
    .comment strong {
      color: var(--texte);
    }
    @media (max-width: 860px) {
      .hero,
      .grille {
        grid-template-columns: 1fr;
      }
      .hero-motif {
        display: none;
      }
      .chiffres {
        grid-template-columns: repeat(3, 1fr);
      }
    }
  `,
})
export class Accueil implements OnInit {
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  private readonly bibliotheque = inject(BibliothequeLocale);

  protected readonly infos = this.bibliotheque.infos;
  protected readonly populaires = signal<PagePopulaire[] | null>(null);
  protected readonly mode = signal<Mode>('exact');
  protected texte = '';
  protected reseau = false;

  protected readonly modes: Array<{ valeur: Mode; nom: string; aide: string }> = [
    { valeur: 'exact', nom: 'Exact', aide: "Le texte entouré d'espaces" },
    { valeur: 'bruit', nom: 'Bruit', aide: 'Le texte au milieu de lettres au hasard' },
    { valeur: 'page', nom: 'Page', aide: 'La page entière, complétée par des espaces' },
  ];

  protected readonly chiffres = computed(() => {
    const c = this.infos()?.constantes;
    return [
      { nom: 'symboles', valeur: c ? c.alphabet.length : 29 },
      { nom: 'caractères par page', valeur: (c?.longueur_page ?? 3200).toLocaleString('fr-FR') },
      { nom: 'pages par volume', valeur: c?.pages ?? 410 },
      { nom: 'volumes par étagère', valeur: c?.volumes ?? 32 },
      { nom: 'étagères × murs', valeur: `${c?.etageres ?? 5} × ${c?.murs ?? 4}` },
      {
        nom: 'chiffres pour un hexagone',
        valeur: (c?.longueur_max_hexagone ?? 3004).toLocaleString('fr-FR'),
      },
    ];
  });

  ngOnInit(): void {
    this.api.infos().subscribe((infos) =>
      this.api.pagesPopulaires(infos.identifiant).subscribe({
        next: (r) => this.populaires.set(r.elements),
        error: () => this.populaires.set([]),
      }),
    );
  }

  protected chercher(): void {
    if (!this.texte.trim()) return;
    this.router.navigate(['/recherche'], {
      queryParams: { texte: this.texte, mode: this.mode(), reseau: this.reseau ? 1 : null },
    });
  }

  protected auHasard(): void {
    this.api.hasard().subscribe(({ adresse }) => this.router.navigate(['/page', adresse]));
  }

  protected court(adresse: string): string {
    const c = lireAdresse(adresse);
    return c
      ? `${abreger(c.hexagone)} · mur ${c.mur} · étagère ${c.etagere} · volume ${c.volume} · page ${c.page}`
      : adresse;
  }
}
