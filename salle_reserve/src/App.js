
import React, { useEffect, useState } from 'react';
import './App.css';
import { login, request } from './api';
import Clock from './Clock';

const dashboards = {
    admin: { title: 'Administrateur', description: 'Gérez les salles, les enseignants, les cours et les accès.' },
    responsable: { title: 'Responsable', description: 'Gérez les réservations, les disponibilités et les emplois du temps.' },
    enseignant: { title: 'Enseignant', description: 'Consultez votre emploi du temps et gérez vos réservations.' },
};

function navigate(path) {
    if (window.location.pathname !== path) window.history.replaceState(null, '', path);
}

function App() {

    const [username, setUsername] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);

    const [error, setError] = useState('');
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let active = true;
        request('/api/user').then((currentUser) => {
            if (!active) return;
            setUser(currentUser);
            navigate(`/dashboard/${currentUser.role}`);
        }).catch((err) => {
            if (!active) return;
            if (err.status !== 401) setError('Impossible de joindre le serveur. Veuillez réessayer.');
            navigate('/');
        }).finally(() => { if (active) setLoading(false); });
        return () => { active = false; };
    }, []);

    // Handle form submission
    const handleSubmit = async (e) => {
        e.preventDefault();

        setError('');

        if (!username.trim() || !password) {
            setError('Veuillez saisir votre nom d’utilisateur et votre mot de passe.');
            return;
        }

        setBusy(true);
        try {
            const result = await login(username.trim(), password);
            setUser(result.user);
            setPassword('');
            navigate(`/dashboard/${result.user.role}`);
        } catch (err) {
            setError(err.status === 422 ? 'Le nom d’utilisateur ou le mot de passe est incorrect.' :
                err.status === 429 ? 'Trop de tentatives. Veuillez réessayer plus tard.' :
                'Connexion impossible. Veuillez réessayer.');
        } finally {
            setBusy(false);
        }
    };

    const handleLogout = async () => {
        setBusy(true);
        setError('');
        try {
            await request('/api/session/logout', { method: 'POST' });
            setUser(null);
            navigate('/');
        } catch (err) {
            if (err.status === 401) {
                setUser(null);
                navigate('/');
            } else {
                setError('Déconnexion impossible. Veuillez réessayer.');
            }
        } finally {
            setBusy(false);
        }
    };

    if (loading) return <div className="login-container" role="status">Chargement de votre session…</div>;

    if (user) {
        const dashboard = dashboards[user.role];
        return (
            <main className="login-container">
                <section className="dashboard-card">
                    <span className="dashboard-label">TIME MANAGER</span>
                    <h1>Tableau de bord · {dashboard ? dashboard.title : 'Compte'}</h1>
                    <p>Bienvenue, {user.username}.</p>
                    <p>{dashboard ? dashboard.description : 'Le rôle de votre compte n’est pas reconnu.'}</p>
                    <p>Les fonctionnalités du tableau de bord arrivent bientôt.</p>
                    {error && <div className="error-message" role="alert">{error}</div>}
                    <button className="login-button" disabled={busy} onClick={handleLogout}>
                        {busy ? 'Déconnexion…' : 'Se déconnecter'}
                    </button>
                </section>
            </main>
        );
    }

    return (
        <main className="login-page">
            <Clock />
            <section className="login-card" aria-labelledby="login-title">
                <div className="brand-lockup" aria-hidden="true"><span className="brand-mark">✦</span></div>
                <div className="card-divider"><span /></div>
                <div className="welcome-text">
                    <span className="eyebrow">VOTRE ESPACE PERSONNEL</span>
                    <h1 id="login-title">Bienvenue <em>!</em></h1>
                    <p>Connectez-vous à votre espace.</p>
                </div>
                <form onSubmit={handleSubmit} noValidate>
                    <div className="input-group">
                        <label htmlFor="username">Nom d’utilisateur</label>
                        <input type="text" id="username" placeholder="Votre nom d’utilisateur" value={username}
                            onChange={(e) => setUsername(e.target.value)} autoComplete="username" />
                    </div>
                    <div className="input-group">
                        <label htmlFor="password">Mot de passe</label>
                        <div className="password-wrapper">
                            <input type={showPassword ? 'text' : 'password'} id="password" placeholder="Votre mot de passe"
                                value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" />
                            <button type="button" className="show-password" onClick={() => setShowPassword(!showPassword)}
                                aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}>
                                {showPassword ? 'Masquer' : 'Afficher'}
                            </button>
                        </div>
                    </div>
                    {error && <div className="error-message" role="alert">{error}</div>}
                    <button type="submit" className="login-button" disabled={busy}>
                        {busy ? 'Connexion…' : 'Se connecter'} <span aria-hidden="true">↗</span>
                    </button>
                </form>
                <div className="card-footer"><span className="footer-diamond">✦</span> RÉSERVATION DES SALLES <span>·</span> EMPLOIS DU TEMPS</div>
            </section>
            <div className="page-footer"><span>VOTRE TEMPS, NOTRE PRIORITÉ.</span></div>
        </main>
    );
}

export default App;
