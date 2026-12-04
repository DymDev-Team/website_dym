# Questionnaire candidat apres entretien

## Intention

Depuis la fiche d'une candidature, le recruteur envoie un lien personnel afin que le candidat complete uniquement les informations encore utiles apres l'entretien. Le recruteur choisit les questions affichees et peut ajouter des questions propres a cet envoi.

## Objectifs

- Proposer les 18 questions professionnelles non facultatives du formulaire DYM comme catalogue a cocher.
- Ne pas redemander le nom, le poste, les coordonnees ou les informations deja connues du dossier.
- Exclure le salaire actuel et les renseignements familiaux, indiques comme facultatifs dans le PDF.
- Permettre l'ajout, la modification et la suppression de questions libres avant l'envoi.
- Afficher le questionnaire rempli et ses reponses dans la fiche de candidature.
- Conserver chaque envoi et autoriser plusieurs questionnaires pour une meme candidature.

## Non-objectifs

- Pas de bibliotheque globale de modeles administrables dans cette premiere version.
- Pas de modification automatique du profil candidat a partir des reponses.
- Pas de notation automatique des reponses.

## Parcours retenu

1. Dans la fiche candidature, le recruteur ouvre `Envoyer un questionnaire`.
2. Il coche au moins une question du catalogue, ajoute au besoin des questions libres et peut modifier l'ordre.
3. Il choisit e-mail, WhatsApp ou copie du lien, comme pour le test psychotechnique existant.
4. Le systeme fige une copie des questions dans une invitation associee a la candidature, genere un lien personnel et l'envoie ou le presente au recruteur.
5. Le candidat ouvre une page publique DYM, repond a toutes les questions selectionnees et valide une seule fois.
6. La fiche candidature affiche l'etat, la date d'envoi, la date de reponse et les reponses. Un autre questionnaire peut ensuite etre cree sans ecraser le precedent.

## Regles et securite

- Toutes les questions choisies ou ajoutees sont obligatoires ; une question non souhaitee doit etre decochee.
- Une invitation expire 14 jours apres son premier envoi. Un renvoi conserve la meme echeance.
- Le lien utilise un jeton aleatoire non devinable ; aucune authentification candidat n'est demandee.
- Une invitation soumise devient en lecture seule et ne peut pas etre remplie une seconde fois.
- Les tailles, le nombre de questions et les reponses sont limites et valides cote serveur.
- Les echecs d'envoi ne marquent pas a tort le message comme envoye.

## Approches considerees

- **Copie par envoi (retenue)** : historique fiable, plusieurs questionnaires possibles et questions libres isolees.
- **Bibliotheque globale** : meilleure reutilisation, mais trop lourde pour le besoin immediat.
- **Formulaire unique sur la candidature** : plus court a coder, mais risque d'ecraser les questions et reponses precedentes.

## Construction prevue

- Une table et un modele d'invitations de questionnaire contenant le jeton, les questions figees, les reponses et les dates.
- Des routes admin pour creer/envoyer et des routes publiques limitees pour afficher/soumettre.
- Un dialogue React de selection des questions dans la fiche candidature.
- Une page React publique adaptee au mobile.
- Une notification e-mail, un texte WhatsApp et des evenements d'historique.
- Des tests fonctionnels pour selection, envoi, acces, expiration, validation, soumission unique et conservation de plusieurs envois.

