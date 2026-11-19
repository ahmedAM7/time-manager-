
import React, { useEffect, useState } from 'react';
import './App.css';
import { login, request } from './api';

const dashboards = {
    admin: { title: 'Administrator', description: 'Manage classrooms, teachers, courses, and access.' },
    responsable: { title: 'Planning Manager', description: 'Manage reservations, availability, and timetables.' },
    enseignant: { title: 'Teacher', description: 'Consult your timetable and manage your reservations.' },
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
            if (err.status !== 401) setError('Unable to reach the server. Please try again.');
            navigate('/');
        }).finally(() => { if (active) setLoading(false); });
        return () => { active = false; };
    }, []);

    // Handle form submission
    const handleSubmit = async (e) => {
        e.preventDefault();

        setError('');

        if (!username.trim() || !password) {
            setError('Please enter your username and password.');
            return;
        }

        setBusy(true);
        try {
            const result = await login(username.trim(), password);
            setUser(result.user);
            setPassword('');
            navigate(`/dashboard/${result.user.role}`);
        } catch (err) {
            setError(err.status === 422 ? 'The username or password is incorrect.' :
                err.status === 429 ? 'Too many attempts. Please try again later.' :
                'Unable to sign in. Please try again.');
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
                setError('Unable to sign out. Please try again.');
            }
        } finally {
            setBusy(false);
        }
    };

    if (loading) return <div className="login-container" role="status">Loading your session…</div>;

    if (user) {
        const dashboard = dashboards[user.role];
        return (
            <main className="login-container">
                <section className="dashboard-card">
                    <span className="dashboard-label">TIME MANAGER</span>
                    <h1>{dashboard ? dashboard.title : 'Account'} dashboard</h1>
                    <p>Welcome, {user.username}.</p>
                    <p>{dashboard ? dashboard.description : 'Your account has an unrecognized role.'}</p>
                    <p>Dashboard features are coming soon.</p>
                    {error && <div className="error-message" role="alert">{error}</div>}
                    <button className="login-button" disabled={busy} onClick={handleLogout}>
                        {busy ? 'Signing out…' : 'Sign out'}
                    </button>
                </section>
            </main>
        );
    }

    return (
        <div className="login-container">

            <div className="login-card">

                {/* Left branding section */}
                <div className="brand-section">

                    <div className="brand-logo">
                        TM
                    </div>

                    <h1>Time Manager</h1>

                    <p className="brand-description">
                        Manage your time.
                        Organize your work.
                        Stay productive.
                    </p>

                    <div className="brand-footer">
                        Smart Management System
                    </div>

                </div>


                {/* Right login section */}
                <div className="form-section">

                    <div className="form-content">

                        <div className="welcome-text">
                            <span>WELCOME BACK</span>

                            <h2>Sign in to your account</h2>

                            <p>
                                Enter your credentials to access
                                your dashboard.
                            </p>
                        </div>


                        <form onSubmit={handleSubmit} noValidate>

                            {/* Username */}
                            <div className="input-group">

                                <label htmlFor="username">
                                    Username
                                </label>

                                <input
                                    type="text"
                                    id="username"
                                    placeholder="Enter your username"
                                    value={username}
                                    onChange={(e) => setUsername(e.target.value)}
                                    autoComplete="username"
                                />

                            </div>


                            {/* Password */}
                            <div className="input-group">

                                <div className="password-label">
                                    <label htmlFor="password">
                                        Password
                                    </label>
                                </div>

                                <div className="password-wrapper">

                                    <input
                                        type={showPassword ? "text" : "password"}
                                        id="password"
                                        placeholder="Enter your password"
                                        value={password}
                                        onChange={(e) => setPassword(e.target.value)}
                                        autoComplete="current-password"
                                    />

                                    <button
                                        type="button"
                                        className="show-password"
                                        onClick={() => setShowPassword(!showPassword)}
                                    >
                                        {showPassword ? "Hide" : "Show"}
                                    </button>

                                </div>

                            </div>


                            {/* Error message */}
                            {error && (
                                <div className="error-message" role="alert">
                                    {error}
                                </div>
                            )}

                            {/* Login button */}
                            <button type="submit" className="login-button" disabled={busy}>
                                {busy ? 'Signing in…' : 'Sign In'}
                            </button>

                        </form>


                        <div className="form-footer">
                            © 2026 Time Manager. All rights reserved.
                        </div>

                    </div>

                </div>

            </div>

        </div>
    );
}

export default App;
