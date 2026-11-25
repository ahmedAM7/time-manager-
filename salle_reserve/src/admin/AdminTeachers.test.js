import { fireEvent, render, screen } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const teacher = { id: 7, nom: 'Benali', prenom: 'Sara', email: 'sara@example.test', actif: true, user_id: 17 };
const page = (enseignants, last_page = 1) => ({ enseignants, pagination: { last_page } });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const fill = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } });

async function openTeachers() {
    request.mockReset().mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } }).mockResolvedValueOnce(page([teacher]));
    render(<AdminDashboard username="admin" onExpired={jest.fn()} />);
    click('Enseignants');
    await screen.findByText('Sara Benali');
}

test('searches by email and retains the query on the next page', async () => {
    await openTeachers();
    request.mockResolvedValueOnce(page([teacher], 2)).mockResolvedValueOnce(page([{ ...teacher, prenom: 'Karim' }], 2));
    fill('Nom, prénom ou e-mail', ' @example.test '); click('Rechercher');
    await screen.findByText('Page 1 sur 2'); click('Suivant');
    await screen.findByText('Karim Benali');
    const url = new URL(request.mock.calls.at(-1)[0], 'http://localhost');
    expect(url.pathname).toBe('/api/enseignants');
    expect(Object.fromEntries(url.searchParams)).toEqual({ search: '@example.test', page: '2', per_page: '10' });
});

test('creates a profile after correcting validation and edits without changing login access', async () => {
    await openTeachers();
    click('+ Ajouter un enseignant');
    fill('Nom', 'Amrani'); fill('Prénom', 'Nora'); fill('Adresse e-mail', teacher.email);
    fill('Nom d’utilisateur', 'nora'); fill('Mot de passe temporaire', 'temporary123'); fill('Confirmer le mot de passe', 'temporary123');
    request.mockRejectedValueOnce({ status: 422, fields: { email: ['Duplicate'] } }); click('Enregistrer');
    await screen.findByRole('alert');
    expect(screen.getByLabelText('Adresse e-mail')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByLabelText('Prénom')).toHaveValue('Nora');
    const profile = { nom: 'Amrani', prenom: 'Nora', email: 'nora@example.test' };
    fill('Adresse e-mail', profile.email);
    request.mockResolvedValueOnce({ message: 'Enseignant créé avec succès.' }).mockResolvedValueOnce(page([{ ...teacher, ...profile }]));
    click('Enregistrer'); await screen.findByText('Nora Amrani');
    expect(request).toHaveBeenCalledWith('/api/enseignants', { method: 'POST', body: JSON.stringify({ ...profile, username: 'nora', password: 'temporary123', password_confirmation: 'temporary123' }) });
    click('Modifier Nora Amrani'); fill('Nom', 'Mansouri');
    request.mockResolvedValueOnce({ message: 'Enseignant modifié avec succès.' }).mockResolvedValueOnce(page([{ ...teacher, ...profile, nom: 'Mansouri' }]));
    click('Enregistrer'); await screen.findByText('Nora Mansouri');
    expect(request).toHaveBeenCalledWith('/api/enseignants/7', { method: 'PUT', body: JSON.stringify({ ...profile, nom: 'Mansouri' }) });
});

test('protected history leads to a separate confirmation before disabling a linked login; reactivation is possible', async () => {
    await openTeachers();
    click('Supprimer Sara Benali'); click('Annuler');
    expect(request).toHaveBeenCalledTimes(2);
    click('Supprimer Sara Benali');
    request.mockRejectedValueOnce({ status: 409, message: 'Cet enseignant possède un historique de réservations.' });
    click('Confirmer'); await screen.findByText('Profil conservé');
    expect(request).toHaveBeenCalledWith('/api/enseignants/7', { method: 'DELETE' });
    click('Désactiver ce profil');
    expect(screen.getByText(/sa connexion sera désactivée/)).toBeInTheDocument();
    expect(request).toHaveBeenCalledTimes(3);
    request.mockResolvedValueOnce({}).mockResolvedValueOnce(page([{ ...teacher, actif: false }]));
    click('Confirmer'); await screen.findByText('Inactif');
    expect(request).toHaveBeenCalledWith('/api/enseignants/7', { method: 'PUT', body: '{"actif":false}' });
    click('Réactiver Sara Benali');
    request.mockResolvedValueOnce({}).mockResolvedValueOnce(page([teacher]));
    click('Confirmer'); await screen.findByText('Actif');
    expect(request).toHaveBeenCalledWith('/api/enseignants/7', { method: 'PUT', body: '{"actif":true}' });
});

test('confirmed deletion refreshes the directory and displays the API message', async () => {
    await openTeachers(); click('Supprimer Sara Benali');
    request.mockResolvedValueOnce({ message: 'Enseignant supprimé avec succès.' }).mockResolvedValueOnce(page([]));
    click('Confirmer'); await screen.findByText('Aucun enseignant trouvé.');
    expect(screen.getByRole('status')).toHaveTextContent('Enseignant supprimé avec succès.');
});

test('creates a login for an existing unlinked teacher', async () => {
    request.mockReset().mockResolvedValueOnce({ reservations: [], pagination: { total: 0, last_page: 1 } }).mockResolvedValueOnce(page([{ ...teacher, user_id: null }]));
    render(<AdminDashboard username="admin" onExpired={jest.fn()} />);
    click('Enseignants'); await screen.findByText('Sara Benali'); click('Créer un compte de connexion');
    fill('Nom d’utilisateur', 'sara'); fill('Mot de passe temporaire', 'temporary123'); fill('Confirmer le mot de passe', 'temporary123');
    request.mockResolvedValueOnce({ message: 'Compte de connexion créé.' }).mockResolvedValueOnce(page([teacher]));
    click('Enregistrer'); await screen.findByText('Compte de connexion créé.');
    expect(request).toHaveBeenCalledWith('/api/enseignants/7/account', { method: 'POST', body: JSON.stringify({ username: 'sara', password: 'temporary123', password_confirmation: 'temporary123' }) });
});
