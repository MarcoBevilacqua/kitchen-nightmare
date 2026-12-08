/**
 * Italian UI strings (spec 000, R13). A plain typed object, no i18n library: think of it as
 * Laravel's `lang/it/*.php`, organised by screen. Functions are used where a value is interpolated.
 */
export const strings = {
  common: {
    appName: 'Kitchen Nightmare',
    loading: 'Caricamento…',
    serverError: 'Si è verificato un errore. Riprova.',
    retry: 'Riprova',
    networkError: 'Impossibile raggiungere il server. Controlla la connessione.',
    offlineBanner: 'Sei offline. Alcune azioni non sono disponibili.',
    offlineReason: 'Sei offline: connettiti a internet per continuare.',
    cancel: 'Annulla',
    back: 'Indietro',
  },
  notices: {
    sessionEnded: 'Sessione terminata. Accedi di nuovo.',
    accountDeleted: 'Il tuo account è stato eliminato.',
  },
  throttle: {
    tryAgainIn: (seconds: number) =>
      `Troppi tentativi. Riprova tra ${seconds} ${seconds === 1 ? 'secondo' : 'secondi'}.`,
  },
  fields: {
    name: 'Nome',
    email: 'Indirizzo email',
    password: 'Password',
    currentPassword: 'Password attuale',
    newPassword: 'Nuova password',
    confirmPassword: 'Conferma password',
    confirmNewPassword: 'Conferma nuova password',
    code: 'Codice di verifica',
    passwordMismatch: 'Le password non coincidono.',
  },
  password: {
    show: 'Mostra password',
    hide: 'Nascondi password',
    /** Short visible text on the toggle; `show`/`hide` are its accessibility labels. */
    showShort: 'Mostra',
    hideShort: 'Nascondi',
    rulesTitle: 'La password deve rispettare queste regole:',
    // Only what the backend enforces (R5): length and the breach check.
    rules: [
      'Almeno 8 caratteri',
      'Al massimo 128 caratteri',
      'Non deve comparire in violazioni di dati note',
    ],
  },
  consent: {
    // The sentence is split around the two links: `prefix` + terms + `middle` + privacy.
    prefix: 'Dichiaro di avere almeno 18 anni e accetto i ',
    terms: 'Termini di servizio',
    middle: ' e l’',
    privacy: 'Informativa sulla privacy',
    label: 'Conferma età e accettazione dei termini',
    required: 'Devi accettare per continuare.',
  },
  login: {
    title: 'Accedi',
    submit: 'Accedi',
    createAccount: 'Crea un account',
    forgotPassword: 'Password dimenticata?',
    invalidCredentials: 'Email o password non corretti.',
  },
  register: {
    title: 'Crea account',
    submit: 'Crea account',
    haveAccount: 'Hai già un account? Accedi',
    emailTaken: 'Questo indirizzo email è già registrato.',
    signIn: 'Accedi',
  },
  verifyEmail: {
    title: 'Verifica la tua email',
    sentTo: (email: string) => `Abbiamo inviato un codice a 6 cifre a ${email}.`,
    submit: 'Verifica',
    resend: 'Invia un nuovo codice',
    resendIn: (seconds: number) => `Invia un nuovo codice (${seconds}s)`,
    codeSent: 'Codice inviato.',
    changeEmail: 'Cambia indirizzo email',
    signOut: 'Esci',
    deleteAccount: 'Elimina account',
    wrongCode: 'Codice errato.',
    attemptsLeft: (n: number) => `Tentativi rimasti: ${n}.`,
    expiredCode: 'Il codice è scaduto. Richiedine uno nuovo.',
    exhaustedCode: 'Troppi tentativi errati. Richiedi un nuovo codice.',
  },
  forgotPassword: {
    title: 'Password dimenticata',
    submit: 'Invia codice',
    sent: 'Se l’indirizzo è registrato, riceverai un codice via email.',
    backToLogin: 'Torna ad accedere',
  },
  resetPassword: {
    title: 'Imposta una nuova password',
    submit: 'Imposta password',
    backToLogin: 'Torna ad accedere',
    codeRejected: 'Il codice non è valido o è scaduto. Richiedi un nuovo codice.',
  },
  changePassword: {
    title: 'Cambia password',
    submit: 'Cambia password',
    done: 'Password aggiornata.',
  },
  confirmEmail: {
    title: 'Conferma email',
    sentTo: (email: string) =>
      `Abbiamo inviato un codice a 6 cifre a ${email}. Inseriscilo per confermare il nuovo indirizzo.`,
    submit: 'Conferma',
  },
  changeEmail: {
    title: 'Cambia indirizzo email',
    submit: 'Invia codice',
  },
  profile: {
    title: 'Profilo',
    save: 'Salva',
    saved: 'Profilo aggiornato.',
    changeEmail: 'Cambia email',
    changePassword: 'Cambia password',
    signOut: 'Esci',
    deleteAccount: 'Elimina account',
    editName: 'Cambia nome',
    pendingEmail: (email: string) =>
      `In attesa di conferma: ${email}. Inserisci il codice che ti abbiamo inviato.`,
    enterCode: 'Inserisci codice',
  },
  deleteAccount: {
    title: 'Elimina account',
    warning: 'Verranno eliminati definitivamente il tuo account e tutti i tuoi dati. L’operazione non si può annullare.',
    // AC-38: what is lost, one line each.
    consequences: [
      'Il tuo account',
      'Le tue ricevute, con i file originali',
      'I tuoi prezzi di riferimento personali',
      'Le tue sostituzioni di prezzo (override)',
      'I prezzi appresi dalle tue ricevute',
    ],
    submit: 'Elimina il mio account',
  },
} as const;
