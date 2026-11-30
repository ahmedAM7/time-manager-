<?php

namespace Database\Seeders;

use App\Models\Cours;
use App\Models\Salle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $rooms = [
            ['Amphi Atlas', 'Bloc A, rez-de-chaussée', 100, 150],
            ['Amphi Ibn Rochd', 'Bloc B, rez-de-chaussée', 80, 120],
            ['TD A101', 'Bloc A, 1er étage', 25, 40],
            ['TD A102', 'Bloc A, 1er étage', 25, 40],
            ['TD A103', 'Bloc A, 1er étage', 25, 40],
            ['TD B201', 'Bloc B, 2e étage', 25, 40],
            ['TD B202', 'Bloc B, 2e étage', 25, 40],
            ['TD B203', 'Bloc B, 2e étage', 25, 40],
            ['Labo Informatique 1', 'Bloc C, 1er étage', 16, 24],
            ['Labo Informatique 2', 'Bloc C, 1er étage', 16, 24],
            ['Labo Réseaux', 'Bloc C, 2e étage', 16, 24],
            ['Labo Systèmes', 'Bloc C, 2e étage', 16, 24],
        ];
        $courses = [
            'Algorithmique' => 'Concevoir et comparer des algorithmes de recherche et de tri.',
            'Structures de données' => 'Manipuler des listes, des piles, des files et des arbres.',
            'Bases de données' => 'Modéliser une base relationnelle et écrire des requêtes SQL.',
            'Développement web' => 'Construire une interface React reliée à une API Laravel.',
            'Programmation orientée objet' => 'Utiliser les classes, les associations et l’héritage.',
            'Génie logiciel' => 'Analyser les besoins et modéliser une application en UML.',
            'Réseaux informatiques' => 'Configurer un réseau local et comprendre l’adressage IP.',
            'Systèmes d’exploitation' => 'Étudier les processus, la mémoire et les systèmes de fichiers.',
            'Architecture des ordinateurs' => 'Comprendre les échanges entre processeur, mémoire et périphériques.',
            'Sécurité informatique' => 'Étudier l’authentification et le contrôle des accès.',
            'Mathématiques discrètes' => 'Résoudre des problèmes de logique et de théorie des graphes.',
            'Probabilités et statistiques' => 'Analyser des données et interpréter des distributions.',
        ];

        [$addedRooms, $addedCourses] = DB::transaction(function () use ($rooms, $courses) {
            $statuses = array_merge(array_fill(0, 9, 'disponible'), ['maintenance', 'maintenance', 'inactive']);
            shuffle($statuses);
            $addedRooms = $addedCourses = 0;
            foreach ($rooms as $index => [$name, $location, $min, $max]) {
                $room = Salle::firstOrCreate(['nom' => $name], [
                    'localisation' => $location, 'capacite' => random_int($min, $max), 'statut' => $statuses[$index],
                ]);
                $addedRooms += (int) $room->wasRecentlyCreated;
            }
            foreach ($courses as $name => $description) {
                $course = Cours::firstOrCreate(['nom' => $name], ['description' => $description]);
                $addedCourses += (int) $course->wasRecentlyCreated;
            }
            return [$addedRooms, $addedCourses];
        });

        $this->command?->info("Salles ajoutées : $addedRooms ; cours ajoutés : $addedCourses.");
    }
}
