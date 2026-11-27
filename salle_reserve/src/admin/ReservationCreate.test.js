import { fireEvent, render, screen } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';
import { request } from '../api';

jest.mock('../api', () => ({ request: jest.fn() }));
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const change = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const rows = (key, records, last = 1) => ({ [key]: records, pagination: { last_page: last, total: records.length } });
const created = { id: 71, salle: { nom: 'Amphi A' }, cours: { nom: 'Analyse' }, enseignant: { prenom: 'Sara', nom: 'Benali' }, date: '2099-01-01', heure_debut: '10:00:00', heure_fin: '11:00:00', statut: 'confirmee' };

async function openForm(fromHistory = false) {
    request.mockReset().mockResolvedValueOnce(rows('reservations', []));
    render(<AdminDashboard role="responsable" username="planning" onExpired={jest.fn()} />);
    await screen.findByText('Aucune réservation confirmée aujourd’hui.');
    if (fromHistory) {
        request.mockResolvedValueOnce(rows('reservations', []));
        click('Réservations'); await screen.findByText('Aucune réservation à afficher.');
    }
    request.mockResolvedValueOnce(rows('salles', [{ id: 2, nom: 'Amphi A', statut: 'disponible' }, { id: 3, nom: 'Fermée', statut: 'maintenance' }]))
        .mockResolvedValueOnce(rows('enseignants', [{ id: 1, nom: 'Inactif', prenom: 'Paul', actif: false }], 2))
        .mockResolvedValueOnce(rows('cours', [{ id: 5, nom: 'Analyse' }]));
    click('+ Nouvelle réservation');
    await screen.findByRole('option', { name: 'Amphi A' });
    expect(screen.queryByRole('option', { name: 'Fermée' })).not.toBeInTheDocument();
    expect(screen.queryByRole('option', { name: 'Paul Inactif' })).not.toBeInTheDocument();
    request.mockResolvedValueOnce(rows('enseignants', [{ id: 4, nom: 'Benali', prenom: 'Sara', actif: true }], 2));
    click('Charger d’autres enseignants'); await screen.findByRole('option', { name: 'Sara Benali' });
    change('Salle', '2'); change('Cours', '5'); change('Enseignant', '4');
    change('Date', created.date); change('Heure de début', '10:00'); change('Heure de fin', '11:00');
}

test('creates a reservation with eligible records from paged lists and refreshes history', async () => {
    await openForm(true);
    request.mockResolvedValueOnce({ message: 'Réservation créée avec succès.' }).mockResolvedValueOnce(rows('reservations', [created]));
    click('Créer la réservation');
    await screen.findByRole('heading', { name: 'Toutes les réservations' });
    expect(await screen.findByText('Amphi A')).toBeInTheDocument();
    expect(screen.getByText('Réservation créée avec succès.')).toBeInTheDocument();
    const post = request.mock.calls.find(([, opts]) => opts.method === 'POST');
    expect(post[0]).toBe('/api/reservations');
    expect(JSON.parse(post[1].body)).toEqual({ salle_id: 2, cours_id: 5, enseignant_id: 4, date: created.date, heure_debut: '10:00', heure_fin: '11:00' });
});

test.each([['salle_id', 'Salle', 'Cette salle est déjà réservée pour ce créneau.'],
    ['enseignant_id', 'Enseignant', 'Cet enseignant a déjà une réservation pour ce créneau.']])(
    'shows a booking conflict against %s while preserving the form', async (field, label, message) => {
        await openForm();
        request.mockRejectedValueOnce({ status: 422, fields: { [field]: [message] } });
        click('Créer la réservation'); await screen.findByText(message);
        expect(screen.getByLabelText(label)).toHaveAccessibleDescription(message);
        expect(screen.getByLabelText('Heure de début')).toHaveValue('10:00');
        expect(screen.getByLabelText('Cours')).toHaveValue('5');
    });

test('rejects a reversed slot locally and can cancel without submitting', async () => {
    await openForm(); change('Heure de fin', '09:00'); click('Créer la réservation');
    expect(screen.getByText('L’heure de fin doit suivre l’heure de début.')).toBeInTheDocument();
    request.mockResolvedValueOnce(rows('reservations', [])); click('Annuler');
    await screen.findByText('Aucune réservation confirmée aujourd’hui.');
    expect(request.mock.calls.some(([, opts]) => opts.method === 'POST')).toBe(false);
});
