import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import AdminDashboard from './AdminDashboard';

const room = { id: 7, nom: 'A-101', capacite: 30, localisation: 'Bloc A', statut: 'disponible' };
const listing = (salles, last_page = 1) => ({ salles, pagination: { last_page } });
const reply = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });
const click = name => fireEvent.click(screen.getByRole('button', { name }));
const change = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const lastRequest = () => global.fetch.mock.calls[global.fetch.mock.calls.length - 1];

async function openRooms() {
    global.fetch = jest.fn().mockResolvedValueOnce(reply({ reservations: [], pagination: { total: 0, last_page: 1 } }))
        .mockResolvedValueOnce(reply(listing([room])));
    render(<AdminDashboard username="admin" onExpired={jest.fn()} />);
    click('Salles');
    await screen.findByText(room.nom);
}

test('combines filters, keeps them on the next page, and resets to the full list', async () => {
    await openRooms();
    change('Nom ou localisation', ' Bloc A '); change('Capacité minimale', '20'); change('Statut', 'disponible');
    fetch.mockResolvedValueOnce(reply(listing([room], 2)));
    click('Rechercher');
    await screen.findByText('Page 1 sur 2');
    fetch.mockResolvedValueOnce(reply(listing([{ ...room, nom: 'A-202' }], 2)));
    click('Suivant');
    await screen.findByText('A-202');
    expect(Object.fromEntries(new URL(lastRequest()[0]).searchParams)).toEqual({ page: '2', per_page: '10', search: 'Bloc A', min_capacite: '20', statut: 'disponible' });
    fetch.mockResolvedValueOnce(reply(listing([])));
    click('Réinitialiser');
    await screen.findByText('Aucune salle trouvée.');
    expect(Object.fromEntries(new URL(lastRequest()[0]).searchParams)).toEqual({ page: '1', per_page: '10' });
});

test('preserves the create form after validation and refreshes the list after a successful POST and PUT', async () => {
    await openRooms();
    click('+ Ajouter une salle');
    change('Nom de la salle', room.nom); change('Localisation', room.localisation); change('Capacité', '30');
    fetch.mockResolvedValueOnce(reply({ errors: { nom: ['Duplicate'] } }, 422));
    click('Enregistrer');
    expect(await screen.findByRole('alert')).toHaveTextContent('ne sont pas valides');
    expect(screen.getByLabelText('Nom de la salle')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByLabelText('Localisation')).toHaveValue('Bloc A');
    change('Nom de la salle', 'B-101');
    const created = { ...room, id: 8, nom: 'B-101' };
    fetch.mockResolvedValueOnce(reply({ message: 'Salle créée avec succès.' }, 201)).mockResolvedValueOnce(reply(listing([created])));
    click('Enregistrer');
    await screen.findByText('B-101');
    expect(fetch).toHaveBeenCalledWith(expect.stringMatching(/\/api\/salles$/), expect.objectContaining({ method: 'POST', body: JSON.stringify({ nom: 'B-101', localisation: 'Bloc A', capacite: 30, statut: 'disponible' }) }));
    click('Modifier B-101');
    expect(screen.getByLabelText('Capacité')).toHaveValue(30);
    change('Capacité', '45');
    fetch.mockResolvedValueOnce(reply({ message: 'Salle modifiée avec succès.' })).mockResolvedValueOnce(reply(listing([{ ...created, capacite: 45 }])));
    click('Enregistrer');
    expect(await screen.findByText('45')).toBeInTheDocument();
    expect(fetch).toHaveBeenCalledWith(expect.stringMatching(/\/api\/salles\/8$/), expect.objectContaining({ method: 'PUT', body: expect.stringContaining('"capacite":45') }));
});

test('requires delete confirmation, explains protected history, and refreshes after a successful deletion', async () => {
    await openRooms();
    click('Supprimer A-101'); click('Annuler');
    expect(fetch).toHaveBeenCalledTimes(2);
    const conflict = 'Cette salle ne peut pas être supprimée car elle possède un historique de réservations.';
    fetch.mockResolvedValueOnce(reply({ message: conflict }, 409)).mockResolvedValueOnce(reply(listing([room])));
    click('Supprimer A-101'); click('Confirmer la suppression');
    expect(await screen.findByRole('alert')).toHaveTextContent(conflict);
    await screen.findByText('A-101');
    fetch.mockResolvedValueOnce(reply({ message: 'Salle supprimée avec succès.' })).mockResolvedValueOnce(reply(listing([])));
    click('Supprimer A-101'); click('Confirmer la suppression');
    await screen.findByText('Aucune salle trouvée.');
    expect(fetch).toHaveBeenCalledWith(expect.stringMatching(/\/api\/salles\/7$/), expect.objectContaining({ method: 'DELETE' }));
    click('Fermer le message');
    await waitFor(() => expect(screen.queryByText('Salle supprimée avec succès.')).not.toBeInTheDocument());
});
