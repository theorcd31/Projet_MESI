/** Jeu de données simulé (dates relatives à aujourd'hui), cohérent avec les comptes de démo du contrat. */
import type { Modalite, RoleCode, SessionStatut } from '@/api/types'

export interface MockUser {
  id: number
  nom: string
  prenom: string
  email: string
  role: RoleCode
  actif: boolean
  telephone?: string | null
  entrepriseId?: number
  derniereConnexion: string | null
}

const day = (offset: number) => {
  const d = new Date()
  d.setHours(9, 0, 0, 0)
  d.setDate(d.getDate() + offset)
  return d.toISOString()
}

const users: MockUser[] = [
  { id: 1, nom: 'Durand', prenom: 'Alice', email: 'admin@formactiv.fr', role: 'ROLE_ADMIN', actif: true, derniereConnexion: day(-1) },
  { id: 2, nom: 'Lefèvre', prenom: 'Marc', email: 'responsable@formactiv.fr', role: 'ROLE_RESPONSABLE', actif: true, derniereConnexion: day(-2) },
  { id: 3, nom: 'Bernard', prenom: 'Julien', email: 'formateur@formactiv.fr', role: 'ROLE_FORMATEUR', actif: true, derniereConnexion: day(-3) },
  { id: 4, nom: 'Martin', prenom: 'Claire', email: 'apprenant@formactiv.fr', role: 'ROLE_APPRENANT', actif: true, telephone: '06 12 34 56 78', entrepriseId: 1, derniereConnexion: day(-1) },
  { id: 5, nom: 'Petit', prenom: 'Sophie', email: 'client@formactiv.fr', role: 'ROLE_CLIENT', actif: true, entrepriseId: 1, derniereConnexion: day(-5) },
  { id: 6, nom: 'Moreau', prenom: 'Lucas', email: 'lucas.moreau@example.fr', role: 'ROLE_APPRENANT', actif: true, entrepriseId: 1, derniereConnexion: day(-10) },
  { id: 7, nom: 'Roux', prenom: 'Emma', email: 'emma.roux@example.fr', role: 'ROLE_APPRENANT', actif: true, entrepriseId: 1, derniereConnexion: day(-4) },
  { id: 8, nom: 'Fournier', prenom: 'Hugo', email: 'hugo.fournier@example.fr', role: 'ROLE_APPRENANT', actif: false, derniereConnexion: day(-400) },
  { id: 9, nom: 'Girard', prenom: 'Nathalie', email: 'nathalie.girard@formactiv.fr', role: 'ROLE_FORMATEUR', actif: true, derniereConnexion: day(-6) },
]

const competences = [
  { id: 1, code: 'CYB-01', libelle: 'Analyse des risques cyber', typeReferentiel: 'RNCP' },
  { id: 2, code: 'CYB-02', libelle: 'Hygiène informatique', typeReferentiel: 'RNCP' },
  { id: 3, code: 'AGI-01', libelle: 'Méthodes agiles (Scrum)', typeReferentiel: 'INTERNE' },
  { id: 4, code: 'AGI-02', libelle: 'Animation de rituels', typeReferentiel: 'INTERNE' },
  { id: 5, code: 'WEB-01', libelle: 'Développement front-end', typeReferentiel: 'RNCP' },
  { id: 6, code: 'WEB-02', libelle: 'API REST', typeReferentiel: 'RNCP' },
  { id: 7, code: 'XLS-01', libelle: 'Tableaux croisés dynamiques', typeReferentiel: 'INTERNE' },
  { id: 8, code: 'COM-01', libelle: 'Communication écrite', typeReferentiel: 'INTERNE' },
]

const formations = [
  { id: 1, intitule: 'Cybersécurité – Fondamentaux', categorie: 'Informatique', modalite: 'HYBRIDE' as Modalite, dureeHeures: 21, prixHt: 1290, statut: 'PUBLIEE', prerequis: 'Utilisation courante d’un poste de travail.', description: 'Comprendre les menaces, adopter les bons réflexes et analyser les risques de son organisation.', competenceIds: [1, 2] },
  { id: 2, intitule: 'Gestion de projet agile', categorie: 'Management', modalite: 'PRESENTIEL' as Modalite, dureeHeures: 14, prixHt: 990, statut: 'PUBLIEE', prerequis: 'Aucun.', description: 'Piloter un projet avec Scrum : rôles, artefacts, cérémonies et amélioration continue.', competenceIds: [3, 4] },
  { id: 3, intitule: 'Développement Web Full Stack', categorie: 'Informatique', modalite: 'DISTANCIEL' as Modalite, dureeHeures: 70, prixHt: 3900, statut: 'PUBLIEE', prerequis: 'Bases de programmation.', description: 'Concevoir une application web complète : front-end moderne, API REST et base de données.', competenceIds: [5, 6] },
  { id: 4, intitule: 'Excel avancé', categorie: 'Bureautique', modalite: 'PRESENTIEL' as Modalite, dureeHeures: 14, prixHt: 690, statut: 'PUBLIEE', prerequis: 'Maîtrise des fonctions de base d’Excel.', description: 'Tableaux croisés dynamiques, fonctions avancées et automatisation.', competenceIds: [7] },
  { id: 5, intitule: 'Communication professionnelle', categorie: 'Efficacité professionnelle', modalite: 'HYBRIDE' as Modalite, dureeHeures: 14, prixHt: 790, statut: 'PUBLIEE', prerequis: 'Aucun.', description: 'Rédiger des écrits clairs et adaptés, mieux communiquer à l’oral.', competenceIds: [8] },
]

type S = { id: number; formationId: number; dateDebut: string; dateFin: string; capacite: number; lieu: string; modalite: Modalite; statut: SessionStatut; formateurIds: number[] }
const sessions: S[] = [
  { id: 1, formationId: 1, dateDebut: day(14), dateFin: day(16), capacite: 12, lieu: 'Lyon', modalite: 'HYBRIDE', statut: 'OUVERTE', formateurIds: [3] },
  { id: 2, formationId: 2, dateDebut: day(21), dateFin: day(22), capacite: 2, lieu: 'Paris', modalite: 'PRESENTIEL', statut: 'COMPLETE', formateurIds: [9] },
  { id: 3, formationId: 3, dateDebut: day(30), dateFin: day(60), capacite: 15, lieu: 'À distance', modalite: 'DISTANCIEL', statut: 'OUVERTE', formateurIds: [3, 9] },
  { id: 4, formationId: 4, dateDebut: day(-20), dateFin: day(-19), capacite: 10, lieu: 'Lyon', modalite: 'PRESENTIEL', statut: 'CLOTUREE', formateurIds: [3] },
  { id: 5, formationId: 1, dateDebut: day(-60), dateFin: day(-58), capacite: 12, lieu: 'Lyon', modalite: 'HYBRIDE', statut: 'ARCHIVEE', formateurIds: [3] },
  { id: 6, formationId: 5, dateDebut: day(-2), dateFin: day(2), capacite: 12, lieu: 'Marseille', modalite: 'HYBRIDE', statut: 'EN_COURS', formateurIds: [9] },
  { id: 7, formationId: 5, dateDebut: day(45), dateFin: day(46), capacite: 12, lieu: 'Nantes', modalite: 'PRESENTIEL', statut: 'BROUILLON', formateurIds: [] },
  { id: 8, formationId: 2, dateDebut: day(10), dateFin: day(11), capacite: 12, lieu: 'Paris', modalite: 'PRESENTIEL', statut: 'ANNULEE', formateurIds: [9] },
  { id: 9, formationId: 4, dateDebut: day(40), dateFin: day(41), capacite: 10, lieu: 'Lille', modalite: 'PRESENTIEL', statut: 'OUVERTE', formateurIds: [3] },
]

type I = { id: number; utilisateurId: number; sessionId: number; statut: 'CONFIRMEE' | 'EN_ATTENTE_VALIDATION' | 'ANNULEE'; dateInscription: string; tauxCompletion: number; presence: boolean | null }
const inscriptions: I[] = [
  { id: 1, utilisateurId: 4, sessionId: 1, statut: 'CONFIRMEE', dateInscription: day(-10), tauxCompletion: 0, presence: null },
  { id: 2, utilisateurId: 4, sessionId: 4, statut: 'CONFIRMEE', dateInscription: day(-40), tauxCompletion: 100, presence: true },
  { id: 3, utilisateurId: 4, sessionId: 5, statut: 'CONFIRMEE', dateInscription: day(-80), tauxCompletion: 100, presence: true },
  { id: 4, utilisateurId: 4, sessionId: 8, statut: 'ANNULEE', dateInscription: day(-15), tauxCompletion: 0, presence: null },
  { id: 5, utilisateurId: 6, sessionId: 4, statut: 'CONFIRMEE', dateInscription: day(-35), tauxCompletion: 100, presence: true },
  { id: 6, utilisateurId: 7, sessionId: 4, statut: 'CONFIRMEE', dateInscription: day(-33), tauxCompletion: 100, presence: true },
  { id: 7, utilisateurId: 6, sessionId: 2, statut: 'CONFIRMEE', dateInscription: day(-5), tauxCompletion: 0, presence: null },
  { id: 8, utilisateurId: 7, sessionId: 2, statut: 'CONFIRMEE', dateInscription: day(-5), tauxCompletion: 0, presence: null },
]

export const data = {
  nextId: 100,
  users,
  entreprises: [{ id: 1, raisonSociale: 'Transports Rhône-Alpes SA' }],
  competences,
  formations,
  sessions,
  inscriptions,
  satisfactions: [{ inscriptionId: 3, note: 5, commentaire: 'Très bien.', dateReponse: day(-57) }] as { inscriptionId: number; note: number; commentaire: string; dateReponse: string }[],
  certifications: [
    { id: 1, numero: 'FA-7Q2K-93XD', typeDocument: 'CERTIFICAT' as const, dateObtention: day(-57), dateExpiration: day(3 * 365), statut: 'VALIDE' as const, inscriptionId: 3 },
    { id: 2, numero: 'FA-M4TZ-18PB', typeDocument: 'ATTESTATION' as const, dateObtention: day(-18), dateExpiration: null, statut: 'VALIDE' as const, inscriptionId: 2 },
  ],
  grilles: {} as Record<number, { validee: boolean; lignes: { inscriptionId: number; absent: boolean; evaluations: { competenceId: number; note: number | null; niveauAcquis: string | null; commentaire: string }[] }[] }>,
  salaries: [
    { id: 4, nom: 'Martin', prenom: 'Claire', email: 'apprenant@formactiv.fr', tauxCompletion: 72, competencesValidees: 7, inscriptions: 3 },
    { id: 6, nom: 'Moreau', prenom: 'Lucas', email: 'lucas.moreau@example.fr', tauxCompletion: 50, competencesValidees: 3, inscriptions: 2 },
    { id: 7, nom: 'Roux', prenom: 'Emma', email: 'emma.roux@example.fr', tauxCompletion: 45, competencesValidees: 2, inscriptions: 2 },
  ],
  consentements: [
    { finalite: 'NEWSLETTER', accorde: true, dateAction: day(-100), versionTexte: '1.0' },
    { finalite: 'COMMUNICATION_COMMERCIALE', accorde: false, dateAction: day(-100), versionTexte: '1.0' },
    { finalite: 'PARTAGE_ENTREPRISE', accorde: true, dateAction: day(-100), versionTexte: '1.1' },
  ],
  demandes: [
    { id: 1, type: 'ACCES' as const, statut: 'TRAITEE' as const, dateDemande: day(-90), dateEcheance: day(-60), reponse: 'Export transmis par e-mail.' },
  ] as { id: number; type: 'ACCES' | 'EFFACEMENT' | 'LIMITATION' | 'PORTABILITE'; statut: 'OUVERTE' | 'TRAITEE' | 'REFUSEE_PARTIELLEMENT'; dateDemande: string; dateEcheance: string; reponse: string | null }[],
  inscriptionsParMois: (() => {
    const out: { mois: string; total: number }[] = []
    const d = new Date()
    for (let k = 5; k >= 0; k--) {
      const m = new Date(d.getFullYear(), d.getMonth() - k, 1)
      out.push({ mois: `${m.getFullYear()}-${String(m.getMonth() + 1).padStart(2, '0')}`, total: [18, 24, 15, 31, 27, 22][5 - k] })
    }
    return out
  })(),
  audit: [
    { id: 5, action: 'CHANGEMENT_ROLE', horodatage: day(-1), adresseIp: '127.0.0.1', utilisateur: 'admin@formactiv.fr', details: { cible: 'hugo.fournier@example.fr', ancien: 'ROLE_APPRENANT', nouveau: 'ROLE_FORMATEUR' } },
    { id: 4, action: 'EXPORT', horodatage: day(-2), adresseIp: '127.0.0.1', utilisateur: 'client@formactiv.fr', details: { type: 'salaries', format: 'csv' } },
    { id: 3, action: 'LOGIN_FAILURE', horodatage: day(-2), adresseIp: '192.168.1.24', utilisateur: null, details: { email: 'inconnu@example.fr' } },
    { id: 2, action: 'LOGIN_SUCCESS', horodatage: day(-3), adresseIp: '127.0.0.1', utilisateur: 'apprenant@formactiv.fr', details: null },
    { id: 1, action: 'EVALUATION_MODIFIEE', horodatage: day(-18), adresseIp: '127.0.0.1', utilisateur: 'formateur@formactiv.fr', details: { session: 4 } },
  ],
}
