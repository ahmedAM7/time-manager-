import { fireEvent, render, screen } from '@testing-library/react';
import App from './App';
import { request, login } from './api';

jest.mock('./api', () => ({ request: jest.fn(), login: jest.fn() }));

test('teacher must choose a new password before seeing the dashboard', async () => {
    request.mockReset().mockRejectedValueOnce({ status: 401 }).mockResolvedValueOnce({ message: 'Mot de passe modifié.' })
        .mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } });
    login.mockResolvedValueOnce({ user: { username: 'sara', role: 'enseignant', must_change_password: true } });
    render(<App />);
    fireEvent.change(await screen.findByLabelText('Nom d’utilisateur'), { target: { value: 'sara' } });
    fireEvent.change(screen.getByLabelText('Mot de passe'), { target: { value: 'temporary123' } });
    fireEvent.click(screen.getByRole('button', { name: 'Se connecter' }));
    expect(await screen.findByRole('heading', { name: 'Changer votre mot de passe' })).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Mot de passe temporaire'), { target: { value: 'temporary123' } });
    fireEvent.change(screen.getByLabelText('Nouveau mot de passe'), { target: { value: 'permanent123' } });
    fireEvent.change(screen.getByLabelText('Confirmer le nouveau mot de passe'), { target: { value: 'permanent123' } });
    fireEvent.click(screen.getByRole('button', { name: 'Enregistrer le mot de passe' }));
    expect(await screen.findByRole('heading', { name: 'Mes cours du jour' })).toBeInTheDocument();
    await screen.findByText('Aucun cours confirmé pour aujourd’hui.');
    expect(request).toHaveBeenCalledWith('/api/password', { method: 'POST', body: JSON.stringify({ current_password: 'temporary123', password: 'permanent123', password_confirmation: 'permanent123' }) });
});
