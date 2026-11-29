import { render, screen, fireEvent } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const page = comptes => ({ comptes, pagination: { total: comptes.length, last_page: 1 } });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const fill = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } });

test('admin opens both directories, provisions a planner and confirms deactivation', async () => {
    const manager = { id: 2, username: 'planning', role: 'responsable', login_enabled: true, nom: 'Benali', prenom: 'Sara' };
    request.mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } })
        .mockResolvedValueOnce(page([{ id: 1, username: 'admin', role: 'admin', login_enabled: true }]))
        .mockResolvedValueOnce(page([]));
    render(<AdminDashboard username="admin" userId={1} onExpired={jest.fn()} />);
    await screen.findByText('Aucune réservation confirmée aujourd’hui.'); click('Comptes');
    await screen.findByText('admin (vous)');
    expect(screen.queryByRole('button', { name: 'Supprimer admin' })).not.toBeInTheDocument();
    click('Responsables de la planification'); await screen.findByText('Aucun compte trouvé.');
    click('+ Ajouter un responsable de la planification');
    fill('Nom', 'Benali'); fill('Prénom', 'Sara');
    fill('Nom d’utilisateur', 'planning'); fill('Mot de passe temporaire', 'temporaire123'); fill('Confirmer le mot de passe', 'temporaire123');
    request.mockResolvedValueOnce({ message: 'Compte créé.' }).mockResolvedValueOnce(page([manager]));
    click('Enregistrer'); await screen.findByRole('button', { name: 'Modifier planning' });
    expect(screen.getByText('Benali Sara')).toBeInTheDocument();
    expect(request).toHaveBeenCalledWith('/api/comptes/responsable', { method: 'POST', body: JSON.stringify({ nom: 'Benali', prenom: 'Sara', username: 'planning', password: 'temporaire123', password_confirmation: 'temporaire123' }) });
    click('Désactiver planning'); click('Annuler');
    expect(request.mock.calls.some(([, options]) => options.method === 'PUT')).toBe(false);
    click('Désactiver planning');
    request.mockResolvedValueOnce({ message: 'Compte mis à jour.' }).mockResolvedValueOnce(page([{ ...manager, login_enabled: false }]));
    click('Confirmer'); await screen.findByRole('button', { name: 'Réactiver planning' });
    expect(request).toHaveBeenCalledWith('/api/comptes/responsable/2', { method: 'PUT', body: JSON.stringify({ login_enabled: false }) });
});
