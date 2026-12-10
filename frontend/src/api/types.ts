/** Types du contrat (PROJET.md § 4 et § 6). Champs optionnels = tolérance aux variantes de sérialisation. */

export type RoleCode = 'ROLE_ADMIN' | 'ROLE_RESPONSABLE' | 'ROLE_FORMATEUR' | 'ROLE_APPRENANT' | 'ROLE_CLIENT'

export const ROLE_LABELS: Record<RoleCode, string> = {
  ROLE_ADMIN: 'Administrateur',
  ROLE_RESPONSABLE: 'Responsable formation',
  ROLE_FORMATEUR: 'Formateur',
  ROLE_APPRENANT: 'Apprenant',
  ROLE_CLIENT: 'Client entreprise',
}

export interface EntrepriseRef {
  id: number
  raisonSociale?: string
}

export interface Me {
  id: number
  nom: string
  prenom: string
  email: string
  role: RoleCode
  telephone?: string | null
  entreprise?: EntrepriseRef | string | null
}

export type Modalite = 'PRESENTIEL' | 'DISTANCIEL' | 'HYBRIDE'
export type SessionStatut = 'BROUILLON' | 'OUVERTE' | 'COMPLETE' | 'EN_COURS' | 'CLOTUREE' | 'ARCHIVEE' | 'ANNULEE'
export type InscriptionStatut = 'CONFIRMEE' | 'EN_ATTENTE_VALIDATION' | 'ANNULEE'
export type NiveauAcquis = 'NON_ACQUIS' | 'EN_COURS' | 'ACQUIS'

export interface Competence {
  id: number
  code?: string
  libelle: string
  description?: string
  typeReferentiel?: string
}

export interface Personne {
  id: number
  nom: string
  prenom: string
  email?: string
}

export interface SessionResume {
  id: number
  dateDebut: string
  dateFin: string
  lieu?: string
  modalite?: Modalite
  statut?: SessionStatut
  capacite?: number
  placesRestantes?: number
}

export interface Formation {
  id: number
  intitule: string
  description?: string
  dureeHeures?: number
  modalite?: Modalite | string
  prerequis?: string
  statut?: string
  categorie?: string
  prixHt?: number | string
  competences?: Competence[]
  sessions?: SessionResume[]
  prochaineSession?: SessionResume | null
}

export interface Session extends SessionResume {
  formation?: Formation | string
  formateurs?: Personne[]
}

export interface Inscription {
  id: number
  statut: InscriptionStatut
  dateInscription?: string
  tauxCompletion?: number
  presence?: boolean | null
  session?: Session
  satisfaction?: { note: number; commentaire?: string } | null | boolean
}

export interface Certification {
  id: number
  numero: string
  typeDocument: 'CERTIFICAT' | 'ATTESTATION'
  dateObtention: string
  dateExpiration?: string | null
  statut: 'VALIDE' | 'INVALIDEE'
  formation?: Formation | string
  inscription?: Inscription
  intitule?: string
}

export interface GrilleEvaluationCell {
  competenceId?: number
  competence?: Competence | number | string
  note: number | null
  niveauAcquis: NiveauAcquis | null
  commentaire?: string | null
  validee?: boolean
}

export interface GrilleLigne {
  inscription: number | { id: number } | string
  inscriptionId?: number
  apprenant: Personne
  absent?: boolean
  evaluations: GrilleEvaluationCell[]
}

export interface GrilleEvaluation {
  session: Session
  competences: Competence[]
  lignes: GrilleLigne[]
  validee?: boolean
  /** Date limite de correction après validation (null si non validée). */
  modifiableJusqua?: string | null
}

export interface Consentement {
  finalite: string
  accorde: boolean
  dateAction?: string
  versionTexte?: string
  libelle?: string
}

export type DemandeType = 'ACCES' | 'EFFACEMENT' | 'LIMITATION' | 'PORTABILITE'

export interface DemandeRgpd {
  id: number
  type: DemandeType
  statut: 'OUVERTE' | 'TRAITEE' | 'REFUSEE_PARTIELLEMENT'
  dateDemande: string
  dateEcheance?: string
  reponse?: string | null
}

export interface AdminUtilisateur {
  id: number
  nom: string
  prenom: string
  email: string
  role: RoleCode | { code: RoleCode; libelle?: string }
  actif: boolean
  anonymise?: boolean
  dateDerniereConnexion?: string | null
  entreprise?: EntrepriseRef | string | null
}

export interface AuditEntry {
  id: number
  action: string
  horodatage: string
  adresseIp?: string | null
  utilisateur?: Personne | string | null
  details?: Record<string, unknown> | null
}

export interface Salarie {
  id: number
  nom: string
  prenom: string
  email?: string
  tauxCompletion?: number
  competencesValidees?: number
  inscriptions?: Inscription[] | number
  formationsEnCours?: number
  progression?: number
}

export interface DashboardApprenant {
  formationsSuivies: number
  tauxCompletion: number
  competencesAcquises: number
  competencesTotal: number
  attestations: number
  progression: { competence: string; pourcentage: number }[]
  prochainesSessions: Session[]
}

export interface DashboardPilotage {
  tauxReussite: number
  tauxCompletion: number
  satisfactionMoyenne: number
  sessionsEnCours: number
  inscriptionsParMois: { mois: string; total: number }[]
  sessionsAVenir: Session[]
}

export interface DashboardFormateur {
  sessionsAVenir: Session[] | number
  sessionsAEvaluer: Session[]
  nbApprenants: number
}

export interface DashboardClient {
  salaries: number
  tauxCompletion: number
  competencesValidees: number
  inscriptionsEnCours: number
}
