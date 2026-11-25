import { useState } from 'react';
import { request } from './api';

export default function PasswordChange({ onComplete, onLogout, busy }) {
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    async function submit(event) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const data = Object.fromEntries(form);
        if (data.password !== data.password_confirmation) { setError('Les nouveaux mots de passe ne correspondent pas.'); return; }
        setSaving(true); setError('');
        try {
            await request('/api/password', { method: 'POST', body: JSON.stringify(data) });
            onComplete();
        } catch (err) {
            setError(err.fields?.current_password?.[0] || err.fields?.password?.[0] || 'Impossible de modifier le mot de passe. Veuillez réessayer.');
        } finally { setSaving(false); }
    }
    return <main className="login-container"><section className="login-card" aria-labelledby="password-title">
        <h1 id="password-title">Changer votre mot de passe</h1><p>Pour votre première connexion, choisissez un mot de passe personnel.</p>
        <form onSubmit={submit}>
            <div className="input-group"><label htmlFor="current_password">Mot de passe temporaire</label><input id="current_password" name="current_password" type="password" required autoComplete="current-password" /></div>
            <div className="input-group"><label htmlFor="password_new">Nouveau mot de passe</label><input id="password_new" name="password" type="password" required minLength={8} maxLength={255} autoComplete="new-password" /></div>
            <div className="input-group"><label htmlFor="password_confirm">Confirmer le nouveau mot de passe</label><input id="password_confirm" name="password_confirmation" type="password" required minLength={8} maxLength={255} autoComplete="new-password" /></div>
            {error && <p role="alert" className="error-message">{error}</p>}
            <button className="login-button" disabled={saving}>{saving ? 'Enregistrement…' : 'Enregistrer le mot de passe'}</button>
        </form><button className="show-password" style={{ position: 'static', transform: 'none', marginTop: 20 }} disabled={saving || busy} onClick={onLogout}>Se déconnecter</button>
    </section></main>;
}
