import { fireEvent, render, screen, within } from '@testing-library/react';
import TeacherDashboard from './TeacherDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const person = { id: 4, nom: 'Benali', prenom: 'Sara', actif: true };
const booking = { id: 12, date: '2099-01-01', statut: 'confirmee', heure_debut: '10:00:00', heure_fin: '11:00:00',
    enseignant: person, salle: { id: 1, nom: 'A1', statut: 'disponible' }, cours: { id: 2, nom: 'Math' } };
const page = (key, rows) => ({ [key]: rows, pagination: { total: rows.length, last_page: 1 } });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const change = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
let rows;

beforeEach(() => {
    rows = [];
    request.mockReset().mockImplementation((url, options = {}) => {
        if (url === '/api/mon-profil-enseignant') return Promise.resolve({ enseignant: person });
        if (url.startsWith('/api/mes-reservations')) return Promise.resolve(page('reservations', rows));
        if (url.startsWith('/api/salles')) return Promise.resolve(page('salles', [booking.salle]));
        if (url.startsWith('/api/cours')) return Promise.resolve(page('cours', [booking.cours]));
        if (url === '/api/reservations' && options.method === 'POST') { rows = [booking]; return Promise.resolve({ message: 'Réservation créée.' }); }
        if (url === '/api/reservations/12' && options.method === 'PUT') return Promise.resolve({ message: 'Réservation modifiée.' });
        if (url === '/api/reservations/12/cancel') { rows = [{ ...booking, statut: 'annulee' }]; return Promise.resolve({ message: 'Réservation annulée.' }); }
        return Promise.reject(new Error('Unexpected request: ' + url));
    });
});

test('teacher creates, edits and cancels their own reservation without choosing another teacher', async () => {
    render(<TeacherDashboard username="sara" onExpired={jest.fn()} />);
    await screen.findByText('Aucun cours confirmé pour aujourd’hui.');
    click('Mes réservations');
    click('+ Nouvelle réservation');
    await screen.findByText('Enseignant : Sara Benali');
    await screen.findByRole('option', { name: 'A1' });
    expect(screen.queryByLabelText('Enseignant')).not.toBeInTheDocument();
    change('Salle', '1'); change('Cours', '2'); change('Date', '2099-01-01'); change('Heure de début', '10:00'); change('Heure de fin', '11:00');
    click('Créer la réservation'); await screen.findByText('Réservation créée.');
    expect(JSON.parse(request.mock.calls.find(([, opts]) => opts?.method === 'POST')[1].body).enseignant_id).toBe(4);
    await screen.findByText('01/01/2099'); click('Modifier');
    expect(await screen.findByText('Enseignant : Sara Benali')).toBeInTheDocument();
    change('Heure de fin', '11:30'); click('Enregistrer les modifications');
    await screen.findByText('Réservation modifiée.');
    expect(JSON.parse(request.mock.calls.find(([, opts]) => opts?.method === 'PUT')[1].body).enseignant_id).toBe(4);
    await screen.findByText('01/01/2099'); click('Annuler'); click('Confirmer l’annulation');
    await screen.findByText('Réservation annulée.');
    const table = await screen.findByRole('table', { name: 'Mes réservations' });
    expect(within(table).getByText('Annulée')).toBeInTheDocument();
    expect(within(table).queryByRole('button', { name: 'Modifier' })).not.toBeInTheDocument();
});

test('unlinked teachers see an explanation instead of selecting another teacher', async () => {
    request.mockImplementation(url => url === '/api/mon-profil-enseignant' ? Promise.resolve({ enseignant: null }) : Promise.resolve(page('reservations', [])));
    render(<TeacherDashboard username="unlinked" onExpired={jest.fn()} />);
    await screen.findByText('Aucun cours confirmé pour aujourd’hui.'); click('Mes réservations'); click('+ Nouvelle réservation');
    expect(await screen.findByText(/lié à un profil enseignant actif/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Créer la réservation' })).not.toBeInTheDocument();
});
