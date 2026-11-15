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
        .mockResolvedValueOnce(response(200, { user: { username: 'teacher', role: 'enseignant' } }));
    render(<App />);
    fireEvent.change(await screen.findByLabelText('Username'), { target: { value: 'teacher' } });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'password' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign In' }));
    expect(await screen.findByRole('heading', { name: 'Teacher dashboard' })).toBeInTheDocument();
    expect(window.location.pathname).toBe('/dashboard/enseignant');
});

test('shows an error for incorrect credentials', async () => {
    fetch.mockResolvedValueOnce(response(401, {}))
        .mockResolvedValueOnce(response(204, null))
        .mockResolvedValueOnce(response(422, {}));
    render(<App />);
    fireEvent.change(await screen.findByLabelText('Username'), { target: { value: 'teacher' } });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'wrong' } });
    fireEvent.click(screen.getByRole('button', { name: 'Sign In' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('incorrect');
});

test('restores the session and signs out', async () => {
    fetch.mockResolvedValueOnce(response(200, { username: 'admin', role: 'admin' }))
        .mockResolvedValueOnce(response(204, null));
    render(<App />);
    expect(await screen.findByRole('heading', { name: 'Administrator dashboard' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sign out' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Sign In' })).toBeInTheDocument());
    expect(window.location.pathname).toBe('/');
});
