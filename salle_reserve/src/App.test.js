import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import App from './App';

const response = (status, data) => ({
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
});

beforeEach(() => {
    window.history.replaceState(null, '', '/');
    global.fetch = jest.fn();
});

afterEach(() => jest.restoreAllMocks());

test('signs in and displays the dashboard for the user role', async () => {
    fetch.mockResolvedValueOnce(response(401, {}))
        .mockResolvedValueOnce(response(204, null))
        .mockResolvedValueOnce(response(200, { user: { username: 'teacher', role: 'enseignant' } }))
        .mockResolvedValueOnce(response(200, { reservations: [], pagination: { total: 0, last_page: 1 } }));
    const { container } = render(<App />);
    fireEvent.change(await screen.findByLabelText('Nom d’utilisateur'), { target: { value: 'teacher' } });
    fireEvent.change(screen.getByLabelText('Mot de passe'), { target: { value: 'password' } });
    const originalMatchMedia = window.matchMedia;
    const clock = container.querySelector('.clock-scene');
    let finish;
    const finished = new Promise(resolve => { finish = resolve; });
    clock.animate = jest.fn(() => ({ finished: Promise.resolve() }));
    const card = container.querySelector('.login-card');
    card.animate = jest.fn(() => ({ finished }));
    try {
        window.matchMedia = () => ({ matches: true });
        fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
        await waitFor(() => expect(clock.animate).toHaveBeenCalledTimes(1));
        expect(card.animate).toHaveBeenCalledTimes(1);
        expect(window.location.pathname).toBe('/');
        expect(screen.getByRole('button', { name: 'Connexion…' })).toBeDisabled();
    } finally {
        window.matchMedia = originalMatchMedia;
        finish();
    }
    expect(await screen.findByRole('heading', { name: 'Mes cours du jour' })).toBeInTheDocument();
    expect(await screen.findByText('Aucun cours confirmé pour aujourd’hui.')).toBeInTheDocument();
    expect(window.location.pathname).toBe('/dashboard/enseignant');
    expect(fetch).toHaveBeenNthCalledWith(2, 'http://localhost:8000/sanctum/csrf-cookie', expect.objectContaining({ credentials: 'include' }));
    expect(fetch).toHaveBeenNthCalledWith(3, 'http://localhost:8000/api/session/login', expect.objectContaining({ method: 'POST', credentials: 'include' }));
});

test('shows an error for incorrect credentials', async () => {
    fetch.mockResolvedValueOnce(response(401, {}))
        .mockResolvedValueOnce(response(204, null))
        .mockResolvedValueOnce(response(422, {}));
    render(<App />);
    fireEvent.change(await screen.findByLabelText('Nom d’utilisateur'), { target: { value: 'teacher' } });
    fireEvent.change(screen.getByLabelText('Mot de passe'), { target: { value: 'wrong' } });
    fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('incorrect');
});

test('restores the session and signs out', async () => {
    fetch.mockResolvedValueOnce(response(200, { username: 'admin', role: 'admin' }))
        .mockResolvedValueOnce(response(200, { reservations: [], pagination: { total: 0, last_page: 1 } }))
        .mockResolvedValueOnce(response(204, null));
    render(<App />);
    expect(await screen.findByRole('heading', { name: 'Tableau de bord' })).toBeInTheDocument();
    expect(await screen.findByText('Aucune réservation confirmée aujourd’hui.')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Se déconnecter' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Se connecter' })).toBeInTheDocument());
    expect(window.location.pathname).toBe('/');
    expect(fetch).toHaveBeenLastCalledWith('http://localhost:8000/api/session/logout', expect.objectContaining({ method: 'POST', credentials: 'include' }));
});

test('shows and hides the password and validates empty fields', async () => {
    fetch.mockResolvedValueOnce(response(401, {}));
    render(<App />);
    const password = await screen.findByLabelText('Mot de passe');
    expect(password).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: 'Afficher le mot de passe' }));
    expect(password).toHaveAttribute('type', 'text');
    fireEvent.click(screen.getByRole('button', { name: 'Masquer le mot de passe' }));
    expect(password).toHaveAttribute('type', 'password');
    fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Veuillez saisir');
    expect(fetch).toHaveBeenCalledTimes(1);
});
