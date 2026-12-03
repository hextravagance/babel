import { inject } from '@angular/core';
import { Router, Routes } from '@angular/router';
import { SessionMembre } from './core/session';

/** Les pages du membre : sans session, on passe par la connexion et on revient. */
const membre = () => {
  const session = inject(SessionMembre);
  const router = inject(Router);
  return session.connecte()
    ? true
    : router.createUrlTree(['/connexion'], { queryParams: { retour: location.pathname } });
};

export const routes: Routes = [
  {
    path: '',
    loadComponent: () => import('./pages/accueil').then((m) => m.Accueil),
    title: 'Accueil',
  },
  {
    path: 'page/:adresse',
    loadComponent: () => import('./pages/lecteur').then((m) => m.Lecteur),
    title: 'Lecture',
  },
  {
    path: 'recherche',
    loadComponent: () => import('./pages/recherche').then((m) => m.Recherche),
    title: 'Recherche',
  },
  {
    path: 'l/:slug',
    loadComponent: () => import('./pages/lien-court').then((m) => m.LienCourtOuvert),
    title: 'Lien court',
  },
  {
    path: 'reseau',
    loadComponent: () => import('./pages/reseau').then((m) => m.Reseau),
    title: 'Le réseau',
  },
  {
    path: 'bibliotheques/:bibliotheque',
    loadComponent: () =>
      import('./pages/bibliotheque-distante').then((m) => m.BibliothequeDistante),
    title: 'Bibliothèque',
  },
  {
    path: 'bibliotheques/:bibliotheque/collections/:id',
    loadComponent: () => import('./pages/collection').then((m) => m.CollectionPage),
    title: 'Collection',
  },
  {
    path: 'connexion',
    loadComponent: () => import('./pages/connexion').then((m) => m.Connexion),
    title: 'Connexion',
  },
  {
    path: 'inscription',
    loadComponent: () => import('./pages/inscription').then((m) => m.Inscription),
    title: 'Inscription',
  },
  {
    path: 'moi',
    canActivate: [membre],
    loadComponent: () => import('./pages/moi').then((m) => m.Moi),
    title: 'Mon espace',
  },
  {
    path: 'moi/collections/:id',
    canActivate: [membre],
    loadComponent: () => import('./pages/collection').then((m) => m.CollectionPage),
    title: 'Ma collection',
  },
  { path: '**', redirectTo: '' },
];
