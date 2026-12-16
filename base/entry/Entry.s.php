<?php
namespace entry;

/**
 * Le champ de saisie : une phrase tapée (« récolte courgette 12 kg ») devient une écriture.
 *
 * Le moteur ne connaît ni la récolte ni les kilos. Il découpe la phrase, cherche le verbe parmi les
 * intentions inscrites ici, puis passe les mots restants aux compléments inscrits, dans l'ordre de
 * leur inscription. Ajouter une intention ou un complément, c'est créer sa classe, son `Ui` et son
 * test, puis l'ajouter à ce registre : le moteur ne change pas (même motif que
 * `VatSetting::CERFA_VERSIONS`, `accounting/vat/Vat.s.php`).
 */
class EntrySetting extends \Settings {

	/**
	 * Les intentions, par clé : la clé voyage dans la réponse (`intention`) et dans le jeton posé par
	 * l'écran. `IntentionSentinel.t.php` tient la liste attendue.
	 */
	const array INTENTIONS = [
		'harvest' => HarvestIntentionLib::class,
		'time' => TimeIntentionLib::class,
		'done' => DoneIntentionLib::class,
		'intervention' => InterventionIntentionLib::class,
	];

	/**
	 * Les compléments, par clé. ⚠️ L'ordre est l'ordre de lecture : un complément réclame ses mots
	 * avant ceux qui le suivent. La semaine passe en tête : la durée prendrait le numéro qui la suit en cours
	 * de frappe (« semaine 4 », pour 46) pour le début d'une durée. La durée passe ensuite : en cours de
	 * frappe, le « h » de « 12 kg 1 h » commence aussi « hier », et la date le prendrait. Elle ne réclame
	 * qu'un nombre suivi d'un mot de durée, que ni « le 12 », ni « 12 octobre », ni « 12/10 » ne portent. La date passe ensuite, parce que
	 * ces trois formes portent un nombre que la quantité prendrait. La saison passe avant la quantité pour
	 * la même raison (« ail 2025 »), et le poids d'une caisse aussi (« 3 caisses de 8 kg »). La quantité passe
	 * avant l'unité, qui lit le mot collé au nombre (« 12kg ») que la quantité a laissé. `Grammar.t.php` le vérifie, et `Response.t.php` pour la semaine.
	 */
	const array COMPLEMENTS = [
		'week' => WeekComplementLib::class,
		'duration' => DurationComplementLib::class,
		'date' => DateComplementLib::class,
		'season' => SeasonComplementLib::class,
		'crateWeight' => CrateWeightComplementLib::class,
		'quantity' => QuantityComplementLib::class,
		'unit' => UnitComplementLib::class,
	];

	/**
	 * Les unités qui se comptent au dixième. La lecture refuse une décimale posée sur une autre : une
	 * demi-botte n'est pas une quantité, et l'arrondir écrirait un nombre que personne n'a tapé.
	 */
	const array DECIMAL_UNITS = [\series\Task::KG];

	/**
	 * Jusqu'où une récolte ou un temps se saisit dans le passé, en jours (16/10 pour la récolte,
	 * 17/10 pour le temps, lot 2 Q6). Au-delà, l'une passe par l'écran de récolte de son intervention, l'autre
	 * par la fiche de temps, qui n'ont pas de borne.
	 */
	const int PAST_DAYS = 31;

	/**
	 * Combien de temps, en secondes, une saisie s'annule encore par sa pastille : le ticket d'annulation
	 * (`HarvestIntentionLib::getCancelKey()`, `TimeIntentionLib::getCancelKey()`) vit ce temps-là. Au-delà des 10 s de la pastille,
	 * pour un réseau lent ; bien en deçà de ce qui ferait d'« Annuler » une correction tardive, qui passe
	 * par l'écran de récolte de l'intervention.
	 */
	const int CANCEL_DELAY = 60;

	/**
	 * La longueur de phrase que le champ lit, en caractères. Chaque frappe relit la phrase entière : sans borne,
	 * un texte collé occuperait le serveur à chaque touche. La plus longue phrase utile, une vente de cent
	 * articles, tient en deçà ; au-delà, la fin ne se lit pas.
	 */
	const int TEXT_MAX = 8000;

	/**
	 * Combien le champ vide propose, au plus, de ce qu'une intention cherche en plus de ses objets
	 * (`EntryLib::search()`) : les produits de la vente, qu'une lettre trouve par dizaines dans un grand catalogue.
	 * Autant que de clients (`SaleIntentionLib::LISTED`).
	 */
	const int SEARCHED = 20;

	/**
	 * L'ordre des vignettes du « + » (`EntryUi::getCreate()`), par univers de l'écran : le justificatif en tête
	 * partout (décidé le 2026-11-01), puis l'univers ouvert (décidé le 2026-10-29). Une clé est celle d'une
	 * intention, ou celle d'un geste qui mène à son écran (`proof`, le justificatif). Une vignette qu'un ordre ne
	 * nomme pas passe à la fin. Le micro, quand la voix existera (S7), s'y placera par rapport au justificatif,
	 * par une décision à prendre alors.
	 */
	const array CREATE_ORDER = [
		'production' => ['proof', 'harvest', 'intervention', 'time', 'sale'],
		'commercialisation' => ['proof', 'sale', 'harvest', 'intervention', 'time'],
		'accounting' => ['proof', 'sale', 'harvest', 'intervention', 'time'],
	];

	/**
	 * L'ordre des écrans hors des trois univers, l'accueil et les réglages.
	 */
	const array CREATE_ORDER_DEFAULT = ['proof', 'sale', 'harvest', 'intervention', 'time'];

	/**
	 * Les mots de liaison, ignorés partout : « 12 kg de courgettes » se lit comme « courgette 12 kg ».
	 */
	const array LINKS = ['de', 'des', 'du', 'd\''];

}

?>
