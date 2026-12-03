import { Component, HostListener, computed, effect, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';
import { BibliothequeLocale } from '../core/bibliotheque';
import { Niveau, abreger, lireAdresse, localiser, voisine } from '../core/adresse';
import { Collection, Page } from '../core/modeles';
import { SessionMembre } from '../core/session';

interface Morceau {
  texte: string;
  marque: boolean;
}

const LARGEUR = 80;

@Component({
  selector: 'babel-lecteur',
  imports: [FormsModule, RouterLink],
  template: `
    @let c = coordonnees();
    <div class="tete">
      <div>
        <p class="surtitre">
          @if (distante()) {
            <span class="badge or">chez {{ bibliotheque() }}</span>
          } @else {
            Cette bibliothèque
          }
        </p>
        @if (c) {
          <h1 class="titre">
            <span title="Hexagone {{ c.hexagone }}"
              >Hexagone <span class="mono">{{ hexagoneCourt() }}</span></span
            >
          </h1>
          <div class="fil">
            <span
              >Mur <strong>{{ c.mur }}</strong></span
            >
            <span
              >Étagère <strong>{{ c.etagere }}</strong></span
            >
            <span
              >Volume <strong>{{ c.volume }}</strong></span
            >
            <span
              >Page <strong>{{ c.page }}</strong> / 410</span
            >
            <button
              type="button"
              class="bouton discret petit"
              (click)="copier(adresse(), 'Adresse copiée')"
            >
              Copier l'adresse
            </button>
          </div>
        }
      </div>
    </div>

    <nav class="navigation" aria-label="Pages voisines">
      <button
        type="button"
        class="bouton petit"
        (click)="aller(-1, 'volume')"
        title="Volume précédent"
      >
        « Volume
      </button>
      <button type="button" class="bouton" (click)="aller(-1, 'page')" title="Page précédente (←)">
        ‹ Page précédente
      </button>
      <span class="espace"></span>
      <details class="plus">
        <summary class="bouton discret petit">Étagère, mur, hexagone…</summary>
        <div class="menu">
          @for (n of niveauxLointains; track n.niveau) {
            <div class="ligne">
              <button type="button" class="bouton petit" (click)="aller(-1, n.niveau)">
                ‹ {{ n.nom }}
              </button>
              <button type="button" class="bouton petit" (click)="aller(1, n.niveau)">
                {{ n.nom }} ›
              </button>
            </div>
          }
        </div>
      </details>
      <span class="espace"></span>
      <button type="button" class="bouton" (click)="aller(1, 'page')" title="Page suivante (→)">
        Page suivante ›
      </button>
      <button
        type="button"
        class="bouton petit"
        (click)="aller(1, 'volume')"
        title="Volume suivant"
      >
        Volume »
      </button>
    </nav>

    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }
    @if (message()) {
      <div class="alerte succes">{{ message() }}</div>
    }

    <div class="disposition">
      <article class="parchemin" [class.charge]="chargement()" aria-live="polite">
        @if (page(); as p) {
          @if (plage() === null && passage()) {
            <p class="absent">Le passage cherché n'est pas sur cette page.</p>
          }
          <pre
            class="texte"
          >@for (ligne of lignes(); track $index) {<span class="l">@for (m of ligne; track $index) {@if (m.marque) {<mark>{{ m.texte }}</mark>} @else {{{ m.texte }}}}</span>
}</pre>
          <div class="folio">— {{ coordonnees()?.page }} —</div>
        } @else if (chargement()) {
          <p class="attente">
            <span class="chargement"></span> On va chercher le volume sur son étagère…
          </p>
        }
      </article>

      <aside class="panneau">
        @if (page(); as p) {
          <section class="carte">
            <p class="surtitre">Cette page</p>
            <div class="vote">
              <button
                type="button"
                class="bouton"
                [class.actif]="p.mon_vote === 1"
                (click)="voter(1)"
                [disabled]="!session.connecte()"
                title="Pour"
              >
                ▲
              </button>
              <strong class="score">{{ p.score }}</strong>
              <button
                type="button"
                class="bouton"
                [class.actif]="p.mon_vote === -1"
                (click)="voter(-1)"
                [disabled]="!session.connecte()"
                title="Contre"
              >
                ▼
              </button>
              <span class="faible">score (votes + marque-pages)</span>
            </div>

            @if (session.connecte()) {
              @if (p.marque_page) {
                <button type="button" class="bouton actif large" (click)="retirerMarquePage()">
                  ★ Dans mes marque-pages
                </button>
              } @else {
                <button type="button" class="bouton large" (click)="garder()">
                  ☆ Garder en marque-page
                </button>
              }

              <div class="ligne ranger">
                <select [(ngModel)]="collectionChoisie" name="collection" aria-label="Collection">
                  <option [ngValue]="null" disabled>Ranger dans une collection…</option>
                  @for (col of collections(); track col.id) {
                    <option [ngValue]="col.id">{{ col.nom }} ({{ col.nombre_pages }})</option>
                  }
                </select>
                <button
                  type="button"
                  class="bouton"
                  (click)="ranger()"
                  [disabled]="!collectionChoisie"
                >
                  Ranger
                </button>
              </div>
            } @else {
              <p class="faible">
                <a routerLink="/connexion">Connectez-vous</a> pour voter, garder cette page ou la
                ranger dans une collection.
              </p>
            }
          </section>

          <section class="carte">
            <p class="surtitre">Partager</p>
            @if (lien()) {
              <div class="ligne">
                <code class="tronque grandit">{{ lien() }}</code>
                <button type="button" class="bouton petit" (click)="copier(lien()!, 'Lien copié')">
                  Copier
                </button>
              </div>
            } @else {
              <button type="button" class="bouton large" (click)="partager()">
                Créer un lien court{{ plage() ? ' (avec le passage surligné)' : '' }}
              </button>
            }
          </section>

          <section class="carte">
            <p class="surtitre">Annotations ({{ p.annotations.length }})</p>
            @for (a of p.annotations; track a.id) {
              <div class="annotation" [class.privee]="!a.est_publique">
                <div class="ligne faible">
                  <strong class="auteur">{{ a.auteur.pseudo }}</strong>
                  <span>{{ a.cree_le.slice(0, 10) }}</span>
                  @if (!a.est_publique) {
                    <span class="badge">privée</span>
                  }
                  <span class="espace"></span>
                  @if (a.est_a_moi) {
                    <button
                      type="button"
                      class="bouton discret petit danger"
                      (click)="supprimerAnnotation(a.id)"
                    >
                      Supprimer
                    </button>
                  } @else if (session.connecte()) {
                    <button type="button" class="bouton discret petit" (click)="signaler(a.id)">
                      Signaler
                    </button>
                  }
                </div>
                <p>{{ a.contenu }}</p>
              </div>
            } @empty {
              <p class="faible">Personne n'a encore rien écrit ici.</p>
            }

            @if (session.connecte()) {
              <form (ngSubmit)="annoter()" class="annoter">
                <textarea
                  name="note"
                  [(ngModel)]="note"
                  placeholder="Votre annotation…"
                  maxlength="2000"
                  rows="3"
                ></textarea>
                <div class="ligne">
                  <label class="case"
                    ><input type="checkbox" name="publique" [(ngModel)]="notePublique" />
                    publique</label
                  >
                  <span class="espace"></span>
                  <button type="submit" class="bouton petit" [disabled]="!note.trim()">
                    Annoter
                  </button>
                </div>
              </form>
            }
          </section>
        }
      </aside>
    </div>
  `,
  styles: `
    .tete {
      margin-bottom: 1rem;
    }
    .titre {
      font-size: 1.8rem;
      margin-bottom: 0.3rem;
    }
    .fil {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem 1.2rem;
      align-items: center;
      color: var(--texte-doux);
    }
    .fil strong {
      color: var(--texte);
      font-family: var(--serif);
      font-size: 1.1rem;
    }
    .navigation {
      display: flex;
      gap: 0.5rem;
      align-items: center;
      flex-wrap: wrap;
      padding: 0.6rem;
      border: 1px solid var(--bord-doux);
      border-radius: var(--rayon);
      background: var(--encre-2);
      margin-bottom: 1rem;
    }
    .plus {
      position: relative;
    }
    .plus summary {
      list-style: none;
    }
    .plus summary::-webkit-details-marker {
      display: none;
    }
    .menu {
      position: absolute;
      top: calc(100% + 6px);
      left: 50%;
      transform: translateX(-50%);
      z-index: 5;
      display: grid;
      gap: 0.4rem;
      padding: 0.6rem;
      background: var(--encre-3);
      border: 1px solid var(--bord);
      border-radius: var(--rayon);
      box-shadow: var(--ombre);
    }
    .disposition {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 320px;
      gap: 1.25rem;
      align-items: start;
    }
    .parchemin {
      background: linear-gradient(180deg, var(--parchemin), var(--parchemin-2));
      color: var(--parchemin-encre);
      border-radius: 6px;
      padding: clamp(1rem, 3vw, 2rem) clamp(0.8rem, 3vw, 2.2rem) 1.4rem;
      box-shadow:
        0 0 0 1px rgba(0, 0, 0, 0.4),
        0 20px 50px rgba(0, 0, 0, 0.5),
        inset 0 0 60px rgba(120, 90, 40, 0.18);
      container-type: inline-size;
      min-height: 30rem;
      transition: opacity 0.2s;
    }
    .parchemin.charge {
      opacity: 0.55;
    }
    .texte {
      margin: 0 auto;
      width: max-content;
      font-family: var(--mono);
      /* 80 caractères de chasse fixe (0,62 em chacun) tiennent toujours dans la largeur de la page */
      font-size: clamp(0.5rem, calc(100cqi / 50.5), 0.92rem);
      line-height: 1.62;
      letter-spacing: 0.02em;
      white-space: pre;
    }
    .texte mark {
      background: rgba(214, 162, 74, 0.55);
      box-shadow: none;
      color: #1a1206;
    }
    .folio {
      text-align: center;
      font-family: var(--serif);
      color: rgba(42, 33, 21, 0.55);
      margin-top: 1rem;
    }
    .absent,
    .attente {
      font-family: var(--serif);
      color: rgba(42, 33, 21, 0.7);
      text-align: center;
    }
    .panneau .carte {
      padding: 1rem 1.1rem;
    }
    .vote {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      margin-bottom: 0.9rem;
    }
    .score {
      font-family: var(--serif);
      font-size: 1.4rem;
      min-width: 2ch;
      text-align: center;
    }
    .large {
      width: 100%;
      white-space: normal;
      text-align: center;
    }
    .ranger {
      margin-top: 0.6rem;
      flex-wrap: nowrap;
    }
    .annotation {
      border-left: 2px solid var(--or);
      padding: 0.2rem 0 0.2rem 0.7rem;
      margin-bottom: 0.8rem;
    }
    .annotation.privee {
      border-left-color: var(--bord);
    }
    .annotation p {
      margin: 0.2rem 0 0;
      white-space: pre-wrap;
    }
    .auteur {
      color: var(--texte);
    }
    .annoter textarea {
      margin-bottom: 0.4rem;
    }
    @media (max-width: 1100px) {
      .disposition {
        grid-template-columns: 1fr;
      }
    }
  `,
})
export class Lecteur {
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  private readonly locale = inject(BibliothequeLocale);
  protected readonly session = inject(SessionMembre);

  /** Paramètres de la route : /page/:adresse?bibliotheque=…&passage=… */
  readonly adresse = input.required<string>();
  readonly bibliotheque = input<string | undefined>();
  readonly passage = input<string | undefined>();

  protected readonly page = signal<Page | null>(null);
  protected readonly chargement = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly message = signal<string | null>(null);
  protected readonly lien = signal<string | null>(null);
  protected readonly collections = signal<Collection[]>([]);
  protected collectionChoisie: string | null = null;
  protected note = '';
  protected notePublique = true;

  protected readonly niveauxLointains: Array<{ niveau: Niveau; nom: string }> = [
    { niveau: 'etagere', nom: 'Étagère' },
    { niveau: 'mur', nom: 'Mur' },
    { niveau: 'hexagone', nom: 'Hexagone' },
  ];

  protected readonly coordonnees = computed(() => lireAdresse(this.adresse()));
  protected readonly hexagoneCourt = computed(() => abreger(this.coordonnees()?.hexagone ?? '', 8));
  protected readonly distante = computed(() => {
    const b = this.bibliotheque();
    return !!b && b !== this.locale.infos()?.identifiant;
  });

  /** F4 : où est le passage cherché dans le texte de la page. */
  protected readonly plage = computed(() => {
    const p = this.page();
    return p ? localiser(p.texte, this.passage() ?? null) : null;
  });

  /** Le texte en 40 lignes de 80 caractères, découpées autour du passage surligné. */
  protected readonly lignes = computed<Morceau[][]>(() => {
    const p = this.page();
    if (!p) return [];
    const plage = this.plage();
    const lignes: Morceau[][] = [];
    for (let debut = 0; debut < p.texte.length; debut += LARGEUR) {
      const fin = debut + LARGEUR;
      const ligne = p.texte.slice(debut, fin);
      if (!plage || plage[1] <= debut || plage[0] >= fin) {
        lignes.push([{ texte: ligne, marque: false }]);
        continue;
      }
      const a = Math.max(plage[0], debut) - debut;
      const b = Math.min(plage[1], fin) - debut;
      lignes.push(
        [
          { texte: ligne.slice(0, a), marque: false },
          { texte: ligne.slice(a, b), marque: true },
          { texte: ligne.slice(b), marque: false },
        ].filter((m) => m.texte !== ''),
      );
    }
    return lignes;
  });

  constructor() {
    effect(() => this.charger(this.adresse(), this.bibliotheque()));
    effect(() => {
      if (this.session.connecte()) {
        this.api.mesCollections().subscribe((r) => this.collections.set(r.elements));
      }
    });
  }

  @HostListener('document:keydown', ['$event'])
  protected clavier(e: KeyboardEvent): void {
    const cible = e.target as HTMLElement | null;
    if (cible && ['INPUT', 'TEXTAREA', 'SELECT'].includes(cible.tagName)) return;
    if (e.key === 'ArrowRight') this.aller(1, 'page');
    if (e.key === 'ArrowLeft') this.aller(-1, 'page');
  }

  private charger(adresse: string, bibliotheque: string | undefined): void {
    this.chargement.set(true);
    this.erreur.set(null);
    this.lien.set(null);
    this.api.page(adresse, bibliotheque).subscribe({
      next: (p) => {
        this.page.set(p);
        this.chargement.set(false);
      },
      error: (e) => {
        this.erreur.set(messageErreur(e));
        this.chargement.set(false);
      },
    });
  }

  private recharger(): void {
    this.charger(this.adresse(), this.bibliotheque());
  }

  /** F6 : la page voisine, en gardant la bibliothèque mais pas le passage. */
  protected aller(sens: 1 | -1, niveau: Niveau): void {
    const dernier = this.locale.infos()?.constantes.dernier_hexagone;
    if (!dernier) return;
    const suivante = voisine(this.adresse(), sens, niveau, dernier);
    if (suivante) {
      this.router.navigate(['/page', suivante], {
        queryParams: { bibliotheque: this.bibliotheque() ?? null },
      });
    }
  }

  private cible(): { bibliotheque: string; adresse: string } {
    const p = this.page()!;
    return { bibliotheque: p.bibliotheque, adresse: p.adresse };
  }

  private informer(texte: string): void {
    this.message.set(texte);
    setTimeout(() => this.message.set(null), 2500);
  }

  private echec = (e: unknown) => this.erreur.set(messageErreur(e));

  protected voter(valeur: 1 | -1): void {
    const p = this.page()!;
    const appel =
      p.mon_vote === valeur
        ? this.api.retirerVote(p.adresse, this.bibliotheque())
        : this.api.voter(p.adresse, valeur, this.bibliotheque());
    appel.subscribe({ next: () => this.recharger(), error: this.echec });
  }

  protected garder(): void {
    const { bibliotheque, adresse } = this.cible();
    this.api.garder(bibliotheque, adresse, null).subscribe({
      next: () => {
        this.informer('Page gardée dans vos marque-pages');
        this.recharger();
      },
      error: this.echec,
    });
  }

  protected retirerMarquePage(): void {
    const id = this.page()?.marque_page?.id;
    if (!id) return;
    this.api.retirerMarquePage(id).subscribe({ next: () => this.recharger(), error: this.echec });
  }

  protected ranger(): void {
    if (!this.collectionChoisie) return;
    const { bibliotheque, adresse } = this.cible();
    const nom = this.collections().find((c) => c.id === this.collectionChoisie)?.nom;
    this.api.rangerPage(this.collectionChoisie, bibliotheque, adresse).subscribe({
      next: () => {
        this.informer(`Page rangée dans « ${nom} »`);
        this.collectionChoisie = null;
        this.api.mesCollections().subscribe((r) => this.collections.set(r.elements));
      },
      error: this.echec,
    });
  }

  protected partager(): void {
    const { bibliotheque, adresse } = this.cible();
    const plage = this.plage();
    const passage = plage ? this.page()!.texte.slice(plage[0], plage[1]) : null;
    this.api.creerLienCourt(bibliotheque, adresse, passage).subscribe({
      next: (l) => this.lien.set(`${location.origin}/l/${l.slug}`),
      error: this.echec,
    });
  }

  protected annoter(): void {
    const { bibliotheque, adresse } = this.cible();
    this.api.annoter(bibliotheque, adresse, this.note.trim(), this.notePublique).subscribe({
      next: () => {
        this.note = '';
        this.recharger();
      },
      error: this.echec,
    });
  }

  protected supprimerAnnotation(id: string): void {
    this.api.supprimerAnnotation(id).subscribe({ next: () => this.recharger(), error: this.echec });
  }

  protected signaler(id: string): void {
    const motif = prompt('Pourquoi signaler cette annotation ?');
    if (!motif?.trim()) return;
    this.api.signalerAnnotation(id, motif.trim()).subscribe({
      next: () => this.informer("Merci : l'annotation est signalée à l'administrateur."),
      error: this.echec,
    });
  }

  protected copier(texte: string, confirmation: string): void {
    navigator.clipboard?.writeText(texte).then(() => this.informer(confirmation));
  }
}
