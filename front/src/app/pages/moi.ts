import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';
import { abreger, lireAdresse } from '../core/adresse';
import { Annotation, Collection, LienCourt, MarquePage, RecherchePassee } from '../core/modeles';
import { SessionMembre } from '../core/session';

type Onglet = 'marque-pages' | 'collections' | 'annotations' | 'liens' | 'historique';

@Component({
  selector: 'babel-moi',
  imports: [FormsModule, RouterLink],
  template: `
    <div class="ligne tete">
      <div>
        <p class="surtitre">Mon espace</p>
        <h1>{{ session.utilisateur()?.pseudo }}</h1>
      </div>
      <span class="espace"></span>
      @if (session.utilisateur()?.role === 'admin') {
        <a class="bouton" href="/admin">Back-office</a>
      }
    </div>

    <nav class="onglets" role="tablist">
      @for (o of onglets; track o.cle) {
        <button
          type="button"
          role="tab"
          [class.actif]="onglet() === o.cle"
          [attr.aria-selected]="onglet() === o.cle"
          (click)="ouvrir(o.cle)"
        >
          {{ o.nom }}
          @if (compte(o.cle) !== null) {
            <span class="nombre">{{ compte(o.cle) }}</span>
          }
        </button>
      }
    </nav>

    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }

    <section class="carte">
      @switch (onglet()) {
        @case ('marque-pages') {
          <ul class="liste">
            @for (m of marquePages(); track m.id) {
              <li>
                <span class="etoile">★</span>
                <div class="grandit">
                  <a
                    class="mono"
                    [routerLink]="['/page', m.adresse]"
                    [queryParams]="{ bibliotheque: m.bibliotheque }"
                    >{{ court(m.adresse) }}</a
                  >
                  <div class="faible">
                    {{ m.titre ?? 'Sans titre' }} · {{ m.bibliotheque }} ·
                    {{ m.cree_le.slice(0, 10) }}
                  </div>
                </div>
                @if (m.a_convertir) {
                  <span class="badge" title="Importée, pas encore retrouvée ici">à convertir</span>
                }
                <button
                  type="button"
                  class="bouton discret petit danger"
                  (click)="retirerMarquePage(m.id)"
                >
                  Retirer
                </button>
              </li>
            } @empty {
              <li class="vide">
                Aucun marque-page. Gardez une page en la lisant : ☆ Garder en marque-page.
              </li>
            }
          </ul>
        }
        @case ('collections') {
          <form class="nouvelle ligne" (ngSubmit)="creerCollection()">
            <input
              type="text"
              name="nom"
              [(ngModel)]="nomCollection"
              placeholder="Nom d'une nouvelle collection"
              maxlength="100"
            />
            <label class="case"
              ><input type="checkbox" name="publique" [(ngModel)]="collectionPublique" />
              publique</label
            >
            <button type="submit" class="bouton principal" [disabled]="!nomCollection.trim()">
              Créer
            </button>
          </form>
          <ul class="liste">
            @for (c of collections(); track c.id) {
              <li>
                <div class="grandit">
                  <a [routerLink]="['/moi/collections', c.id]"
                    ><strong>{{ c.nom }}</strong></a
                  >
                  <div class="faible">
                    {{ c.nombre_pages }} page(s) · modifiée le {{ c.maj_le.slice(0, 10) }}
                  </div>
                </div>
                @if (c.masquee) {
                  <span class="badge ko">masquée par la modération</span>
                }
                <span class="badge" [class.or]="c.est_publique">{{
                  c.est_publique ? 'publique' : 'privée'
                }}</span>
              </li>
            } @empty {
              <li class="vide">
                Aucune collection. Créez-en une, puis rangez-y des pages depuis le lecteur.
              </li>
            }
          </ul>
        }
        @case ('annotations') {
          <ul class="liste">
            @for (a of annotations(); track a.id) {
              <li class="annotation">
                <div class="grandit">
                  <p>{{ a.contenu }}</p>
                  <a
                    class="mono faible"
                    [routerLink]="['/page', a.adresse]"
                    [queryParams]="{ bibliotheque: a.bibliotheque }"
                    >{{ court(a.adresse) }}</a
                  >
                </div>
                <span class="badge" [class.or]="a.est_publique">{{
                  a.est_publique ? 'publique' : 'privée'
                }}</span>
                @if (a.masquee) {
                  <span class="badge ko">masquée</span>
                }
                <button
                  type="button"
                  class="bouton discret petit danger"
                  (click)="supprimerAnnotation(a.id)"
                >
                  Supprimer
                </button>
              </li>
            } @empty {
              <li class="vide">Aucune annotation.</li>
            }
          </ul>
        }
        @case ('liens') {
          <ul class="liste">
            @for (l of liens(); track l.slug) {
              <li>
                <code>/l/{{ l.slug }}</code>
                <span class="grandit faible tronque">{{
                  l.passage ? '« ' + l.passage + ' »' : ''
                }}</span>
                <span class="faible">{{ l.visites ?? 0 }} visite(s)</span>
                <button type="button" class="bouton discret petit" (click)="copier(l.slug)">
                  Copier
                </button>
                <button
                  type="button"
                  class="bouton discret petit danger"
                  (click)="supprimerLien(l.slug)"
                >
                  Supprimer
                </button>
              </li>
            } @empty {
              <li class="vide">Aucun lien court. Partagez une page depuis le lecteur.</li>
            }
          </ul>
        }
        @case ('historique') {
          <div class="ligne">
            <p class="faible">Vos recherches passées, visibles de vous seul.</p>
            <span class="espace"></span>
            @if (recherches().length) {
              <button type="button" class="bouton petit danger" (click)="viderHistorique()">
                Vider l'historique
              </button>
            }
          </div>
          <ul class="liste">
            @for (r of recherches(); track r.id) {
              <li>
                <a
                  class="grandit tronque"
                  routerLink="/recherche"
                  [queryParams]="{
                    texte: r.texte,
                    mode: r.mode,
                    reseau: r.portee === 'reseau' ? 1 : null,
                  }"
                  >{{ r.texte }}</a
                >
                <span class="badge">{{ r.mode }}</span>
                <span class="badge">{{ r.portee === 'reseau' ? 'réseau' : 'ici' }}</span>
                <span class="faible">{{ r.cree_le.slice(0, 10) }}</span>
              </li>
            } @empty {
              <li class="vide">Aucune recherche enregistrée.</li>
            }
          </ul>
        }
      }
    </section>
  `,
  styles: `
    .tete {
      margin-bottom: 1rem;
    }
    .onglets {
      display: flex;
      gap: 0.25rem;
      border-bottom: 1px solid var(--bord-doux);
      margin-bottom: 1rem;
      overflow-x: auto;
    }
    .onglets button {
      background: none;
      border: 0;
      border-bottom: 2px solid transparent;
      color: var(--texte-doux);
      padding: 0.6rem 0.9rem;
      font: inherit;
      cursor: pointer;
      white-space: nowrap;
    }
    .onglets button.actif {
      color: var(--or-vif);
      border-bottom-color: var(--or);
    }
    .nombre {
      font-size: 0.75rem;
      background: var(--encre-3);
      border-radius: 999px;
      padding: 0 0.45rem;
      margin-left: 0.3rem;
    }
    .etoile {
      color: var(--or);
    }
    .nouvelle {
      flex-wrap: nowrap;
      margin-bottom: 0.5rem;
    }
    .annotation p {
      margin: 0 0 0.2rem;
    }
  `,
})
export class Moi implements OnInit {
  private readonly api = inject(Api);
  protected readonly session = inject(SessionMembre);

  protected readonly onglet = signal<Onglet>('marque-pages');
  protected readonly erreur = signal<string | null>(null);
  protected readonly marquePages = signal<MarquePage[]>([]);
  protected readonly collections = signal<Collection[]>([]);
  protected readonly annotations = signal<Annotation[]>([]);
  protected readonly liens = signal<LienCourt[]>([]);
  protected readonly recherches = signal<RecherchePassee[]>([]);
  private readonly totaux = signal<Partial<Record<Onglet, number>>>({});

  protected nomCollection = '';
  protected collectionPublique = false;

  protected readonly onglets: Array<{ cle: Onglet; nom: string }> = [
    { cle: 'marque-pages', nom: 'Marque-pages' },
    { cle: 'collections', nom: 'Collections' },
    { cle: 'annotations', nom: 'Annotations' },
    { cle: 'liens', nom: 'Liens courts' },
    { cle: 'historique', nom: 'Historique' },
  ];

  ngOnInit(): void {
    this.api.moi().subscribe({ error: (e) => this.erreur.set(messageErreur(e)) });
    (['marque-pages', 'collections', 'annotations', 'liens', 'historique'] as Onglet[]).forEach(
      (o) => this.charger(o),
    );
  }

  protected compte(o: Onglet): number | null {
    return this.totaux()[o] ?? null;
  }

  protected ouvrir(o: Onglet): void {
    this.onglet.set(o);
    this.charger(o);
  }

  private charger(o: Onglet): void {
    const total = (n: number) => this.totaux.update((t) => ({ ...t, [o]: n }));
    const echec = (e: unknown) => this.erreur.set(messageErreur(e));
    switch (o) {
      case 'marque-pages':
        this.api.marquePages().subscribe({
          next: (r) => (this.marquePages.set(r.elements), total(r.total)),
          error: echec,
        });
        break;
      case 'collections':
        this.api.mesCollections().subscribe({
          next: (r) => (this.collections.set(r.elements), total(r.total)),
          error: echec,
        });
        break;
      case 'annotations':
        this.api.mesAnnotations().subscribe({
          next: (r) => (this.annotations.set(r.elements), total(r.total)),
          error: echec,
        });
        break;
      case 'liens':
        this.api
          .mesLiensCourts()
          .subscribe({ next: (r) => (this.liens.set(r.elements), total(r.total)), error: echec });
        break;
      case 'historique':
        this.api.mesRecherches().subscribe({
          next: (r) => (this.recherches.set(r.elements), total(r.total)),
          error: echec,
        });
        break;
    }
  }

  protected creerCollection(): void {
    this.api.creerCollection(this.nomCollection.trim(), '', this.collectionPublique).subscribe({
      next: () => {
        this.nomCollection = '';
        this.charger('collections');
      },
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }

  protected retirerMarquePage(id: string): void {
    this.api.retirerMarquePage(id).subscribe(() => this.charger('marque-pages'));
  }

  protected supprimerAnnotation(id: string): void {
    this.api.supprimerAnnotation(id).subscribe(() => this.charger('annotations'));
  }

  protected supprimerLien(slug: string): void {
    this.api.supprimerLienCourt(slug).subscribe(() => this.charger('liens'));
  }

  protected viderHistorique(): void {
    if (confirm('Effacer toutes vos recherches passées ?')) {
      this.api.viderRecherches().subscribe(() => this.charger('historique'));
    }
  }

  protected copier(slug: string): void {
    navigator.clipboard?.writeText(`${location.origin}/l/${slug}`);
  }

  protected court(adresse: string): string {
    const c = lireAdresse(adresse);
    return c ? `${abreger(c.hexagone)}-w${c.mur}-s${c.etagere}-v${c.volume}:${c.page}` : adresse;
  }
}
