---
layout: default
title: Correction par IA
---

# Correction par IA

Le plugin Quiz (`src/plugin/exo`) peut faire corriger les réponses aux questions ouvertes par Claude, avec [Symfony AI](https://symfony.com/doc/current/ai/index.html).

## Configuration

| Paramètre                    | Où                                                 | Valeur par défaut |
|------------------------------|----------------------------------------------------|-------------------|
| `ANTHROPIC_API_KEY`          | Environnement du serveur web **et** du worker      | vide (désactivé)  |
| Activer la correction par IA | Administration > Intégration > Correction par IA   | oui               |
| Modèle Claude                | Administration > Intégration > Correction par IA   | `claude-opus-5-6` |
| Effort de réflexion          | Administration > Intégration > Correction par IA   | Moyen (`medium`)  |

La clé n'est jamais enregistrée en base de données ni affichée. Sans clé, les enseignants corrigent toutes les réponses, comme avant.

Chaque question ouverte a ses propres réglages dans l'éditeur de quiz :

* le type de réponse : texte ou code ;
* le mode : `none` (enseignant seul), `suggestion` (un enseignant valide la note proposée par l'IA) ou `auto` (la note de l'IA est directement donnée à l'étudiant) ;
* le barème et un exemple de bonne réponse. Ils ne sont jamais envoyés aux étudiants.

Le score maximum de la question doit être supérieur à 0.

## Fonctionnement

1. Quand un étudiant termine une tentative, `AiCorrectionManager::requestPaper()` crée une `AiCorrection` et envoie un message `CorrectAnswer` pour chaque réponse.
2. Le worker (file `low_priority`) reçoit le message et `AiCorrector` appelle Claude, qui renvoie une note, un commentaire, une justification pour l'enseignant et un indicateur « à vérifier ».
3. En mode `auto`, la note est appliquée et l'évaluation de l'étudiant est mise à jour. Si une vérification est nécessaire, ou en mode `suggestion`, la réponse attend dans la page de correction du quiz.

| Statut       | Signification                                                        |
|--------------|----------------------------------------------------------------------|
| `pending`    | En attente du worker ou du prochain essai                            |
| `processing` | Appel à l'API en cours                                               |
| `suggested`  | Un enseignant doit valider la note                                   |
| `applied`    | La note de l'IA a été donnée à l'étudiant                            |
| `reviewed`   | Un enseignant a donné la note                                        |
| `failed`     | L'IA n'a pas pu corriger la réponse, un enseignant doit le faire     |

Les erreurs temporaires (limite de débit, API indisponible...) sont retentées 3 fois, puis la correction passe en `failed`. Les autres erreurs (clé invalide, modèle inconnu...) échouent directement. Un enseignant peut relancer l'IA depuis la page de correction.

## Données personnelles

L'énoncé, le barème, l'exemple et la réponse sont envoyés à Anthropic. Le nom de l'étudiant ne l'est pas, sauf s'il l'a écrit dans sa réponse.
