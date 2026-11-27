
import React, { useCallback, useEffect, useRef, useState } from 'react';
import './App.css';
import { login, request } from './api';
import Clock from './Clock';
import AdminDashboard from './admin/AdminDashboard';
import PasswordChange from './PasswordChange';
import TeacherDashboard from './teacher/TeacherDashboard';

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
    const clockRef = useRef(null);
    const cardRef = useRef(null);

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
        if (busy) return;

        setError('');

        if (!username.trim() || !password) {
            setError('Veuillez saisir votre nom d’utilisateur et votre mot de passe.');
            return;
        }

        setBusy(true);
        try {
            const result = await login(username.trim(), password);
            setPassword('');
            const clock = clockRef.current;
            if (!clock) return;
            const card = cardRef.current;
            if (clock.animate && card?.animate && window.matchMedia?.('(prefers-reduced-motion: no-preference)').matches) {
                const timing = { duration: 650, easing: 'cubic-bezier(.45, 0, .55, 1)', fill: 'forwards' };
                await Promise.allSettled([
                    clock.animate([{ translate: '0%' }, { translate: '-100%' }], timing).finished,
                    card.animate([{ translate: '0' }, { translate: '100vw' }], timing).finished,
                ]);
            }
            if (!clock.isConnected) return;
            setUser(result.user);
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

    const handleExpired = useCallback(() => {
        setUser(null);
        setError('Votre session a expiré. Veuillez vous reconnecter.');
        navigate('/');
    }, []);

    if (loading) return <div className="login-container" role="status">Chargement de votre session…</div>;
    if (user?.must_change_password) return <PasswordChange busy={busy} onLogout={handleLogout} onComplete={() => setUser({ ...user, must_change_password: false })} />;
    if (user?.role === 'enseignant') return <TeacherDashboard username={user.username} busy={busy} error={error} onLogout={handleLogout} onExpired={handleExpired} />;
    if (['admin', 'responsable'].includes(user?.role)) return <AdminDashboard role={user.role} username={user.username} busy={busy} error={error}
        onLogout={handleLogout} onExpired={handleExpired} />;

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
            <Clock sceneRef={clockRef} />
            <section ref={cardRef} className="login-card" aria-labelledby="login-title">
                <div className="brand-lockup">
                    <span className="brand-mark" aria-hidden="true">✦</span>
                    <span className="brand-motto">VOTRE TEMPS, NOTRE PRIORITÉ.</span>
                </div>
                <div className="card-divider" aria-hidden="true">
                    <svg width="42" height="16" viewBox="0 0 42 16" focusable="false">
                        <path d="M1 6v4 M11 4v8 M21 1v14 M31 4v8 M41 6v4" stroke="currentColor" />
                    </svg>
                </div>
                <div className="welcome-text">
                    <span className="eyebrow">VOTRE ESPACE PERSONNEL</span>
                    <h1 id="login-title">Bienvenue <em>!</em></h1>
                    <p>Connectez-vous à votre espace.</p>
                </div>
                <form onSubmit={handleSubmit} noValidate>
                    <div className="input-group">
                        <label htmlFor="username">Nom d’utilisateur</label>
                        <div className="login-field">
                            <svg className="field-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <circle cx="12" cy="8" r="3.5" /><path d="M4.5 20a7.5 7.5 0 0 1 15 0" />
                            </svg>
                            <input type="text" id="username" placeholder="Votre nom d’utilisateur" value={username}
                                onChange={(e) => setUsername(e.target.value)} autoComplete="username" />
                        </div>
                    </div>
                    <div className="input-group">
                        <label htmlFor="password">Mot de passe</label>
                        <div className="login-field">
                            <svg className="field-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <rect x="5" y="10" width="14" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2" />
                            </svg>
                            <input type={showPassword ? 'text' : 'password'} id="password" placeholder="Votre mot de passe"
                                value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" />
                            <button type="button" className="show-password" onClick={() => setShowPassword(!showPassword)}
                                aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}>
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                                    <circle cx="12" cy="12" r="3" />
                                    {showPassword && <path d="m3 3 18 18" />}
                                </svg>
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
        </main>
    );
}

export default App;
