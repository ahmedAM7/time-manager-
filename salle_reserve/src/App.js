
import React, { useState } from 'react';
import './App.css';

function App() {

    const [username, setUsername] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);

    const [error, setError] = useState('');
    const [message, setMessage] = useState('');

    // Handle form submission
    const handleSubmit = (e) => {
        e.preventDefault();

        setError('');
        setMessage('');

        if (!username.trim() || !password) {
            setError('Please enter your username and password.');
            return;
        }

        // Backend will be connected later
        setMessage('The login interface is ready. Laravel authentication is not connected yet.');
    };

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

                            {/* Temporary message */}
                            {message && (
                                <div className="success-message" role="status">
                                    {message}
                                </div>
                            )}


                            {/* Login button */}
                            <button type="submit" className="login-button">
                                Sign In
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
