import {
  Component,
  OnDestroy,
  computed,
  effect,
  inject,
  input,
  signal,
  untracked,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Subscription } from 'rxjs';
import { Api, messageErreur } from '../core/api';
import { BibliothequeLocale } from '../core/bibliotheque';
import { abreger, lireAdresse } from '../core/adresse';
import { Mode, RechercheReseauLancee, ResultatPair, ResultatRecherche } from '../core/modeles';
import { TempsReelRecherche } from '../core/temps-reel';

type Suivi = 'temps-reel' | 'interrogation';

@Component({
  selector: 'babel-recherche',
  imports: [FormsModule, RouterLink],
  template: `
    <h1>Chercher un texte</h1>
    <p class="doux">
      Toute phrase écrite avec les 29 symboles est quelque part. Les majuscules, accents et autres
      signes sont normalisés avant la recherche.
    </p>

    <form class="carte formulaire" (ngSubmit)="soumettre()">
      <textarea
        name="texte"
        [(ngModel)]="saisie"
        rows="3"
        placeholder="Où est passé l'été ?"
        required
      ></textarea>
      <div class="ligne">
        <div class="segments" role="group" aria-label="Mode">
          @for (m of modes; track m.valeur) {
            <button
              type="button"
              [class.actif]="choixMode() === m.valeur"
              (click)="choixMode.set(m.valeur)"
            >
              {{ m.nom }}
            </button>
          }
        </div>
        <label class="case"
          ><input type="checkbox" name="reseau" [(ngModel)]="choixReseau" /> dans tout le
          réseau</label
        >
        <span class="espace"></span>
        <button type="submit" class="bouton principal" [disabled]="!saisie.trim()">Chercher</button>
      </div>
      <p class="faible aide">{{ aideMode() }}</p>
    </form>

    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }

    @if (local(); as r) {
      <section class="carte resultat">
        <p class="surtitre">Ici · {{ r.bibliotheque }}</p>
        <p class="normalise">« {{ extrait(r.texte_normalise) }} »</p>
        <div class="ligne">
          <span class="mono adresse">{{ court(r.adresse) }}</span>
          <span class="espace"></span>
          <a
            class="bouton principal"
            [routerLink]="['/page', r.adresse]"
            [queryParams]="{ passage: r.texte_normalise }"
            >Ouvrir la page</a
          >
        </div>
      </section>
    } @else if (enCours()) {
      <p class="doux"><span class="chargement"></span> Calcul de l'adresse…</p>
    }

    @if (reseau(); as lancee) {
      <section class="carte">
        <div class="ligne">
          <h2>Dans le réseau</h2>
          <span class="espace"></span>
          @if (termine()) {
            <span class="badge ok">{{ bilan() }}</span>
          } @else {
            <span class="badge"
              ><span class="chargement"></span> {{ resultats().size }} /
              {{ lancee.interroges.length }}</span
            >
          }
          <span
            class="badge"
            [title]="
              suivi() === 'temps-reel'
                ? 'Résultats poussés par Reverb'
                : 'État relu toutes les 500 ms'
            "
          >
            {{ suivi() === 'temps-reel' ? 'temps réel' : 'interrogation' }}
          </span>
        </div>
        <p class="faible">
          Chaque bibliothèque range les pages avec sa propre clé : la même phrase y a une autre
          adresse.
        </p>

        <ul class="liste">
          @for (pair of lancee.interroges; track pair) {
            @let r = resultats().get(pair);
            <li>
              <strong class="pair">{{ pair }}</strong>
              @if (!r) {
                <span class="badge"><span class="chargement"></span> en attente</span>
              } @else if (r.statut === 'trouve') {
                <span class="mono tronque grandit">{{ court(r.adresse!) }}</span>
                <a
                  class="bouton petit"
                  [routerLink]="['/page', r.adresse]"
                  [queryParams]="{ bibliotheque: pair, passage: r.texte_normalise }"
                  >Lire chez elle</a
                >
              } @else {
                <span class="grandit"></span>
                <span class="badge ko">{{
                  r.statut === 'occupe' ? 'occupée' : 'sans réponse'
                }}</span>
              }
            </li>
          } @empty {
            <li class="vide">Aucune autre bibliothèque en ligne pour l'instant.</li>
          }
          @for (pair of lancee.absents; track pair) {
            <li class="absent">
              <strong class="pair">{{ pair }}</strong>
              <span class="grandit"></span>
              <span class="badge">hors ligne</span>
            </li>
          }
        </ul>
      </section>
    }
  `,
  styles: `
    .formulaire textarea {
      font-size: 1.05rem;
      margin-bottom: 0.75rem;
    }
    .aide {
      margin: 0.6rem 0 0;
    }
    .resultat {
      border-color: rgba(214, 162, 74, 0.35);
    }
    .normalise {
      font-family: var(--serif);
      font-size: 1.25rem;
    }
    .adresse {
      color: var(--texte-doux);
    }
    .pair {
      min-width: 9rem;
    }
    .absent {
      opacity: 0.6;
    }
  `,
})
export class Recherche implements OnDestroy {
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  private readonly locale = inject(BibliothequeLocale);
  private readonly tempsReel = inject(TempsReelRecherche);

  /** /recherche?texte=…&mode=…&reseau=1 */
  readonly texte = input<string | undefined>();
  readonly mode = input<string | undefined>();
  readonly reseau_ = input<string | undefined>(undefined, { alias: 'reseau' });

  protected saisie = '';
  protected choixReseau = false;
  protected readonly choixMode = signal<Mode>('exact');

  protected readonly local = signal<ResultatRecherche | null>(null);
  protected readonly enCours = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly reseau = signal<RechercheReseauLancee | null>(null);
  protected readonly resultats = signal(new Map<string, ResultatPair>());
  protected readonly termine = signal(false);
  protected readonly suivi = signal<Suivi>('interrogation');
  private arreter: () => void = () => {};
  private interrogation?: Subscription;

  protected readonly modes: Array<{ valeur: Mode; nom: string }> = [
    { valeur: 'exact', nom: 'Exact' },
    { valeur: 'bruit', nom: 'Bruit' },
    { valeur: 'page', nom: 'Page entière' },
  ];

  protected readonly aideMode = computed(
    () =>
      ({
        exact: "Exact : le texte entouré d'espaces, le reste de la page aussi.",
        bruit:
          'Bruit : le texte au milieu de lettres tirées au hasard, comme une vraie page de la bibliothèque.',
        page: "Page entière : votre texte est la page, complétée par des espaces jusqu'à 3 200 caractères.",
      })[this.choixMode()],
  );

  protected readonly bilan = computed(() => {
    const lancee = this.reseau();
    if (!lancee) return '';
    const trouves = [...this.resultats().values()].filter((r) => r.statut === 'trouve').length;
    return `${trouves} bibliothèque(s) sur ${lancee.interroges.length + lancee.absents.length} ont répondu`;
  });

  constructor() {
    // La recherche suit l'adresse de la page : on peut la partager, et « précédent » y revient.
    effect(() => {
      const texte = this.texte();
      const mode = (
        ['exact', 'bruit', 'page'].includes(this.mode() ?? '') ? this.mode() : 'exact'
      ) as Mode;
      const reseau = this.reseau_() === '1';
      untracked(() => {
        this.saisie = texte ?? '';
        this.choixMode.set(mode);
        this.choixReseau = reseau;
        if (texte?.trim()) this.lancer(texte, mode, reseau);
      });
    });
  }

  ngOnDestroy(): void {
    this.fermer();
  }

  protected soumettre(): void {
    this.router.navigate([], {
      queryParams: {
        texte: this.saisie,
        mode: this.choixMode(),
        reseau: this.choixReseau ? 1 : null,
      },
    });
  }

  private lancer(texte: string, mode: Mode, reseau: boolean): void {
    this.fermer();
    this.erreur.set(null);
    this.local.set(null);
    this.reseau.set(null);
    this.enCours.set(true);

    if (!reseau) {
      this.api.chercher(texte, mode).subscribe({
        next: (r) => {
          this.local.set(r);
          this.enCours.set(false);
        },
        error: (e) => {
          this.erreur.set(messageErreur(e));
          this.enCours.set(false);
        },
      });
      return;
    }

    this.lancerReseau(texte, mode);
  }

  /** V15 : s'abonner d'abord (si Reverb est là), lancer ensuite, sinon relire l'état toutes les 500 ms. */
  private async lancerReseau(texte: string, mode: Mode): Promise<void> {
    const identifiant = crypto.randomUUID();
    this.resultats.set(new Map());
    this.termine.set(false);

    try {
      this.arreter = await this.tempsReel.abonner(
        this.locale.infos()?.temps_reel ?? null,
        identifiant,
        {
          resultat: (r) => this.recevoir(r),
          terminee: () => this.termine.set(true),
        },
      );
      this.suivi.set(this.locale.infos()?.temps_reel ? 'temps-reel' : 'interrogation');
    } catch {
      this.suivi.set('interrogation');
    }

    this.api.lancerRechercheReseau(identifiant, texte, mode).subscribe({
      next: (lancee) => {
        this.enCours.set(false);
        this.reseau.set(lancee);
        this.local.set({
          bibliotheque: lancee.locale.bibliotheque,
          adresse: lancee.locale.adresse,
          mode: lancee.mode,
          texte_normalise: lancee.texte_normalise,
        });
        if (lancee.interroges.length === 0) this.termine.set(true);
        if (this.suivi() === 'interrogation') {
          this.interrogation = this.tempsReel.interroger(identifiant).subscribe((etat) => {
            etat.resultats.forEach((r) => this.recevoir(r));
            if (etat.etat === 'terminee') this.termine.set(true);
          });
        }
      },
      error: (e) => {
        this.enCours.set(false);
        this.erreur.set(messageErreur(e));
      },
    });
  }

  private recevoir(r: ResultatPair): void {
    this.resultats.update((m) => new Map(m).set(r.bibliotheque, r));
  }

  private fermer(): void {
    this.arreter();
    this.arreter = () => {};
    this.interrogation?.unsubscribe();
  }

  protected court(adresse: string): string {
    const c = lireAdresse(adresse);
    return c ? `${abreger(c.hexagone, 8)}-w${c.mur}-s${c.etagere}-v${c.volume}:${c.page}` : adresse;
  }

  protected extrait(texte: string): string {
    const t = texte.trim();
    return t.length > 160 ? `${t.slice(0, 160)}…` : t;
  }
}
