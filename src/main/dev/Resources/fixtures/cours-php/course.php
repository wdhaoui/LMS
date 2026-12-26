<?php

/**
 * Content of the "Cours PHP" demo course.
 *
 * Each lesson is a HTML file, split in chapters by its <h1> tags.
 * In lessons, the content of <pre> tags is escaped by the loader: write the code as is.
 * In the exam, texts are plain text, with `code` between backquotes.
 */

return [
    'name' => 'Cours PHP : de zéro à la base de données',
    'code' => 'cours-php',
    'description' => 'Apprenez PHP 8 pas à pas : syntaxe, tableaux, fonctions, formulaires, sécurité, programmation orientée objet et bases de données. Le cours se termine par un examen de 10 questions.',
    'objective' => '<p>À la fin de ce cours, vous saurez :</p><ul><li>écrire et exécuter un script PHP 8 ;</li><li>manipuler les variables, les tableaux et les fonctions ;</li><li>traiter un formulaire de façon sécurisée ;</li><li>structurer votre code avec des classes ;</li><li>lire et écrire dans une base de données avec PDO.</li></ul><p><strong>Prérequis :</strong> des notions de HTML. Aucune connaissance en programmation n\'est nécessaire.</p>',

    'student' => [
        'firstName' => 'Emma',
        'lastName' => 'Étudiante',
        'username' => 'etudiant',
        'plainPassword' => 'etudiant',
        'email' => 'etudiant@example.com',
    ],

    'lessons' => [
        ['file' => '01-decouvrir-php.html', 'title' => '1. Découvrir PHP', 'duration' => 30, 'description' => 'Comprendre le rôle de PHP et exécuter un premier script.'],
        ['file' => '02-variables-et-types.html', 'title' => '2. Variables, types et opérateurs', 'duration' => 45, 'description' => 'Stocker des données, manipuler du texte et comparer des valeurs.'],
        ['file' => '03-structures-de-controle.html', 'title' => '3. Conditions et boucles', 'duration' => 45, 'description' => 'Prendre des décisions et répéter des actions.'],
        ['file' => '04-tableaux-et-fonctions.html', 'title' => '4. Tableaux et fonctions', 'duration' => 60, 'description' => 'Regrouper des données et réutiliser son code.'],
        ['file' => '05-formulaires-et-securite.html', 'title' => '5. Formulaires, sessions et sécurité', 'duration' => 60, 'description' => 'Recevoir des données utilisateur sans ouvrir de faille.'],
        ['file' => '06-programmation-orientee-objet.html', 'title' => '6. Programmation orientée objet', 'duration' => 75, 'description' => 'Classes, interfaces, exceptions et organisation du code.'],
        ['file' => '07-bases-de-donnees.html', 'title' => '7. Bases de données avec PDO', 'duration' => 60, 'description' => 'Lire et écrire des données avec des requêtes préparées.'],
    ],

    'exam' => [
        'title' => 'Examen final : 10 questions sur PHP',
        'duration' => 20,
        'description' => '<p>Cet examen comporte <strong>10 questions</strong> notées sur 1 point.</p><ul><li>Il faut <strong>60 %</strong> de bonnes réponses pour réussir.</li><li>Vous avez droit à <strong>3 tentatives</strong>.</li><li>Les questions 7 et 10 attendent plusieurs réponses. Une mauvaise réponse cochée y retire un demi-point.</li><li>La correction expliquée est disponible à la fin de chaque tentative.</li></ul>',
        'successScore' => 60,
        'maxAttempts' => 3,
        'endMessage' => '<p>Examen terminé. Cliquez sur « Voir mes réponses » pour lire la correction expliquée de chaque question.</p>',
        'successMessage' => '<p>Bravo, vous avez réussi l\'examen !</p>',
        'failureMessage' => '<p>Vous n\'avez pas encore atteint 60 %. Relisez les explications et les chapitres concernés, puis réessayez.</p>',
        'questions' => [
            [
                'title' => 'Exécution de PHP',
                'content' => 'Où le code PHP d\'un site web est-il exécuté ?',
                'choices' => [
                    ['Sur le serveur, avant l\'envoi de la page', true],
                    ['Dans le navigateur du visiteur', false],
                    ['Dans la base de données', false],
                    ['Dans le fichier CSS', false],
                ],
                'feedback' => 'PHP s\'exécute côté serveur. Le navigateur ne reçoit que le résultat, en général du HTML.',
            ],
            [
                'title' => 'Balise d\'ouverture',
                'content' => 'Quelle balise ouvre un bloc de code PHP ?',
                'choices' => [
                    ['`<?php`', true],
                    ['`<php>`', false],
                    ['`<script php>`', false],
                    ['`<%php`', false],
                ],
                'feedback' => 'La balise `<?php` ouvre le code. La balise fermante `?>` est à omettre dans un fichier qui ne contient que du PHP.',
            ],
            [
                'title' => 'Comparaison',
                'content' => 'En PHP 8, que renvoie l\'expression `5 === "5"` ?',
                'choices' => [
                    ['`false`, car les types sont différents', true],
                    ['`true`, car les valeurs sont égales', false],
                    ['`null`', false],
                    ['Une erreur fatale', false],
                ],
                'feedback' => '`===` compare la valeur et le type : un entier n\'est pas une chaîne. Avec `==`, le résultat serait `true`.',
            ],
            [
                'title' => 'Guillemets',
                'content' => 'Avec `$prix = 10;`, qu\'affiche `echo \'Prix : $prix\';` ?',
                'choices' => [
                    ['`Prix : $prix`', true],
                    ['`Prix : 10`', false],
                    ['`Prix : `', false],
                    ['Une erreur de syntaxe', false],
                ],
                'feedback' => 'Les guillemets simples n\'interprètent pas les variables. Il faut des guillemets doubles pour afficher `Prix : 10`.',
            ],
            [
                'title' => 'Opérateur ??',
                'content' => 'Si `$_GET[\'nom\']` n\'existe pas, que vaut `$_GET[\'nom\'] ?? \'Invité\'` ?',
                'choices' => [
                    ['`\'Invité\'`', true],
                    ['`null`', false],
                    ['`false`', false],
                    ['Une chaîne vide', false],
                ],
                'feedback' => '`??` renvoie la valeur de droite quand celle de gauche n\'existe pas ou vaut `null`, sans avertissement.',
            ],
            [
                'title' => 'Fonctions de tableau',
                'content' => 'Que renvoie `array_filter([1, 2, 3, 4], fn (int $n) => $n > 2)` ?',
                'choices' => [
                    ['Un tableau contenant `3` et `4`', true],
                    ['Un tableau contenant `1` et `2`', false],
                    ['Le nombre `2`', false],
                    ['`true`', false],
                ],
                'feedback' => '`array_filter` garde les éléments pour lesquels la fonction renvoie `true`. Elle conserve aussi leurs clés, ici 2 et 3.',
            ],
            [
                'title' => 'Expression match',
                'content' => 'Quelles affirmations sur `match` sont vraies ? (2 réponses)',
                'choices' => [
                    ['Elle compare avec `===`', true],
                    ['Elle renvoie une valeur', true],
                    ['Il faut écrire `break` après chaque cas', false],
                    ['Sans cas correspondant, elle renvoie toujours `null`', false],
                ],
                'feedback' => '`match` est une expression à comparaison stricte, sans `break`. Sans cas correspondant ni `default`, elle lève une `UnhandledMatchError`.',
            ],
            [
                'title' => 'Faille XSS',
                'content' => 'Quelle fonction utiliser pour afficher sans risque, dans du HTML, un texte saisi par un utilisateur ?',
                'choices' => [
                    ['`htmlspecialchars()`', true],
                    ['`trim()`', false],
                    ['`password_hash()`', false],
                    ['`json_decode()`', false],
                ],
                'feedback' => '`htmlspecialchars()` convertit les caractères spéciaux comme `<`. Le navigateur affiche alors le texte au lieu de l\'exécuter.',
            ],
            [
                'title' => 'Visibilité',
                'content' => 'Depuis où peut-on lire directement une propriété `private` ?',
                'choices' => [
                    ['Uniquement depuis la classe qui la déclare', true],
                    ['Depuis la classe et toutes ses classes filles', false],
                    ['Depuis n\'importe quel script', false],
                    ['Uniquement depuis une interface', false],
                ],
                'feedback' => '`private` limite l\'accès à la classe elle-même. `protected` l\'étend aux classes filles et `public` à tout le code.',
            ],
            [
                'title' => 'Bonnes pratiques de sécurité',
                'content' => 'Quelles pratiques sont recommandées pour gérer des comptes utilisateurs en base de données ? (2 réponses)',
                'choices' => [
                    ['Utiliser des requêtes préparées', true],
                    ['Hacher les mots de passe avec `password_hash()`', true],
                    ['Stocker les mots de passe avec `md5()`', false],
                    ['Insérer directement `$_POST` dans la requête SQL', false],
                ],
                'feedback' => 'Les requêtes préparées bloquent les injections SQL et `password_hash()` protège les mots de passe. `md5()` est bien trop rapide à casser.',
            ],
        ],
    ],
];
