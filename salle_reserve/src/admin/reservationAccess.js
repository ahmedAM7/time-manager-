const format = new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Casablanca', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });

export function casablancaMinute(now = new Date()) {
    const { year, month, day, hour, minute } = Object.fromEntries(format.formatToParts(now).map(p => [p.type, p.value]));
    return `${year}-${month}-${day}T${hour}:${minute}`;
}

export function canManage(r, now = casablancaMinute()) {
    return r.statut === 'confirmee' && `${r.date}T${r.heure_debut.slice(0, 5)}` > now;
}

export function reservationStatusLabel(r, now) {
    if (r.statut === 'annulee') return 'Annulée';
    return `${r.date}T${r.heure_fin.slice(0, 5)}` <= now ? 'Terminée' : 'Confirmée';
}
