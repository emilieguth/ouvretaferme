<?php
namespace entry;

/**
 * Ce qu'une intention dit à l'écran, pour la classe du moteur qui porte le même nom
 * (`HarvestIntentionUi` pour `HarvestIntentionLib`). `EntryUi` garde ce qui ne dépend d'aucune intention,
 * le verbe qui manque, le refus d'un complément, la complétion du mot en frappe, et confie le reste à
 * l'intention de la lecture : ses suggestions, son étape, ses consignes, ses refus, et les
 * pastilles de l'écriture et de l'annulation (`EntryUi::getIntentions()`).
 */
abstract class IntentionUi {

	/**
	 * Le nom de l'intention, en tête de sa ligne d'écriture et sur son jeton de verbe.
	 */
	abstract public static function getLabel(): string;

	/**
	 * Le jeton du verbe dit dans la phrase, que la lecture suivante relit comme s'il était tapé : un mot de
	 * l'intention (`IntentionLib::getWords()`), par défaut son nom.
	 */
	public static function getToken(): string {
		return static::getLabel();
	}

	/**
	 * La vignette de l'intention parmi celles du « + » (`EntryUi::getCreate()`) : son mot et son icône, et, quand
	 * elle en ouvre plusieurs, les intentions que le champ propose alors (`intentions`). `NULL` pour une intention
	 * que la vignette d'une autre ouvre.
	 */
	public static function getVignette(): ?array {
		return NULL;
	}

	/**
	 * L'intention dans la liste qu'ouvre une vignette qui en propose plusieurs, sous le mot de la vignette en
	 * en-tête : il dit déjà ce qu'elles ont en commun, et la ligne ne dit plus que ce qui les sépare.
	 */
	public static function getVignetteLabel(): string {
		return static::getLabel();
	}

	/**
	 * L'état que pose l'intention choisie dans la liste d'une vignette, quand son libellé le promet
	 * (`getVignetteLabel()`) : le récapitulatif s'ouvre sur lui. `NULL` laisse la phrase le déduire.
	 */
	public static function getVignetteStatus(): ?string {
		return NULL;
	}

	/**
	 * Les suggestions d'une lecture qui a trouvé l'intention et ne refuse rien : ses objets tant que
	 * l'objet manque, les choix de sa question, puis le bouton qui écrit (`getWriteResult()`).
	 *
	 * `$cElement` arrive filtré par les mots en attente (`EntryLib::findObjects()`).
	 */
	abstract public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, \Collection $cAction): array;

	/**
	 * Les familles de ses suggestions que la liste pose en puces (`OmniboxUi::get()`, `chips`), par leur nom.
	 * La boîte les reçoit une fois, au rendu du champ : une famille se nomme donc sans dépendre de la lecture.
	 */
	public static function getChips(): array {
		return [];
	}

	/**
	 * Les jours qu'une écriture retient, quand ses puces en ajoutent au jour dit : le champ retire alors les jetons
	 * de jour qu'elle écarte (`EntryField.load()`). `NULL` pour une intention sans puces de jour.
	 */
	public static function getDays(array $reading): ?array {
		return NULL;
	}

	/**
	 * L'étape d'une lecture dont l'objet est résolu, sans question ni écriture possible : ce que la phrase
	 * attend encore (`EntryUi::getStep()`).
	 */
	abstract public static function getAwaitedStep(): string;

	/**
	 * La question que la liste pose en tête à cette étape (`EntryUi::getResults()`), au-dessus des puces qui la
	 * précisent, dès que la frappe a effacé celle du champ au repos. C'est donc la même que `getPlaceholder()` à
	 * cette étape : champ vide, la liste se tait parce que le champ la pose déjà. `NULL` pour une intention dont les
	 * suggestions disent déjà ce qu'elle attend.
	 */
	public static function getAwaited(array $reading): ?string {
		return NULL;
	}

	/**
	 * Le texte du champ au repos à chaque étape qui suit le verbe.
	 */
	abstract public static function getPlaceholder(array $reading, string $step): string;

	/**
	 * Ce que sont les objets que l'intention connaît par leur nom (`IntentionLib::getKnown()`) : `plant`,
	 * `action` ou `customer`, que le refus d'un mot inconnu nomme (`EntryUi::getUnknownRefusal()`). `NULL` pour
	 * une intention qui ne lit pas d'objet par son nom.
	 */
	public static function getKnownKind(): ?string {
		return NULL;
	}

	/**
	 * Le refus d'une raison que l'intention pose ou dit à sa façon, `NULL` pour celles des compléments,
	 * que `EntryUi::getRefusal()` dit pour toutes.
	 */
	abstract public static function getRefusal(array $reading): ?string;

	/**
	 * L'en-tête d'un refus qui dit un état de la structure et non une faute de la phrase : le nom de ce qu'il
	 * concerne, comme celui des familles de la liste. `NULL` pour une faute, que « À corriger » annonce.
	 */
	public static function getStateGroup(array $reading): ?string {
		return NULL;
	}

	/**
	 * Les suggestions qui suivent le refus : ce qui le corrige dans la phrase même (une coche, une puce), ou un
	 * lien vers l'écran où se corrige ce que la phrase ne peut pas changer (créer le client qu'elle nomme).
	 * Aucune par défaut.
	 */
	public static function getRefusalResults(\structure\Structure $eStructure, array $reading): array {
		return [];
	}

	/**
	 * Les suggestions de ce que le champ vide trouve de l'intention en plus de ses objets
	 * (`IntentionLib::getSearchedLines()`). Leur valeur dit ce que le choix pose (`EntryField.pick()`). Aucune par défaut.
	 */
	public static function getSearchedLineResults(\Collection $cElement): array {
		return [];
	}

	/**
	 * L'icône de l'objet nommé, sur son jeton.
	 */
	abstract public static function getObjectIcon(\Element $eElement): ?string;

	/**
	 * Les jetons des lignes complètes, pour une intention qui en lit après son objet (`lines`) : chacun
	 * `['value', 'label', 'icon']`, son libellé relu comme s'il était tapé. Avec eux, `rest`, ce que la frappe
	 * garde quand un objet choisi dans la liste remplace les mots qui le cherchaient. `NULL` sans lignes.
	 */
	public static function getLines(array $reading): ?array {
		return NULL;
	}

	/**
	 * Le ticket de ce que la phrase a déjà validé, que le champ du « + » montre à côté de sa liste quand la place le
	 * permet : ses lignes n'y sont plus reprises (`receipt` d'un résultat). `NULL` pour une intention qui n'en a pas.
	 */
	public static function getReceipt(array $reading): ?string {
		return NULL;
	}

	/**
	 * Le champ garde le ticket qu'il montre au lieu de le retirer, quand la phrase refuse avant d'avoir relu ce
	 * qu'elle a validé, sans que ce refus n'en change rien (`receiptKept`, `EntryUi::getEntry()`).
	 */
	public static function keepsReceipt(array $reading): bool {
		return FALSE;
	}

	/**
	 * La ligne qui propose, en tête de la liste, d'importer d'un fichier ce que l'intention écrit, pour le mode que
	 * le moteur a retenu (`IntentionLib::getAttach()`), à l'étape que la lecture dit (`hasAttach()`). Une entrée de
	 * la liste qui mène à son adresse (`url`), le panneau qui reçoit le fichier : le champ y remet aussi celui qu'on
	 * glisse sur lui (`EntryAttach`) quand la ligne porte `drop`. Sans l'offre (`IntentionLib::ATTACH_PREVIEW`), elle
	 * mène à l'aperçu de l'offre, qui ne reçoit aucun fichier, et ne porte pas `drop`. Une intention qui rend un mode
	 * la dessine.
	 */
	public static function getAttach(\structure\Structure $eStructure, string $attach): array {
		throw new \Exception('Intention without attach');
	}

	/**
	 * La lecture appelle-t-elle la ligne d'import (`getAttach()`) en tête de sa liste (`EntryUi::getResults()`).
	 */
	public static function hasAttach(array $reading): bool {
		return FALSE;
	}

	/**
	 * Le pavé de l'article en cours, que le champ montre sous sa ligne, et au téléphone à la place du clavier
	 * (`EntryField.setPad()`). `NULL` pour une intention qui n'en a pas, ou hors de ce moment.
	 */
	public static function getPad(array $reading): ?string {
		return NULL;
	}

	/**
	 * Le verbe du bouton qui écrit, ce que l'écriture fait sans rien de ce qu'elle porte (« Enregistrer la récolte »,
	 * « Retirer de la récolte », décidé le 2026-11-01), et sa précision : ce que la phrase ne dit pas de ce qui
	 * s'écrira, que la liste montre à côté du bouton (`getWriteResult()`).
	 */
	abstract public static function getWriteLabel(array $reading): string;

	abstract public static function getWriteDetail(array $reading): string;

	/**
	 * La pastille d'une écriture, comme `toast()` la prend (`package`, `fqn`, `options`, `icon`, `detail`) :
	 * son message vit dans l'`Alert.u.php` du package de l'intention. La vue y ajoute le lien « Annuler » et
	 * le point de départ.
	 */
	abstract public static function getWriteToast(array $reading): array;

	/**
	 * Ce que l'écriture dit, dans l'événement `entryWrite` d'`entry.js`, aux écrans que sa réponse ne
	 * réécrit pas.
	 */
	abstract public static function getWriteEvent(\structure\Structure $eStructure, array $reading): array;

	/**
	 * La pastille et l'événement `entryCancel` d'une annulation, sur ce que
	 * `IntentionLib::getCancellation()` a lu.
	 */
	abstract public static function getCancelToast(array $cancellation): array;

	abstract public static function getCancelEvent(\structure\Structure $eStructure, array $cancellation): array;

	/**
	 * L'adresse où « Annuler » poste l'intention et le jeton de son ticket (`EntryUi::getUndo()`).
	 */
	public static function getCancelUrl(): string {
		return '/entry/entry:doCancel';
	}

	/**
	 * La clé que porte chaque entrée d'une famille que le serveur a coupée (`IntentionLib::sliceShown()`) : l'omnibox
	 * ne compte alors pas ce qui reste, la liste qu'elle reçoit n'en sachant plus le nombre.
	 */
	protected static function getPartial(\Collection $cElement): array {
		return $cElement->getProperty('partial') ? ['partial' => TRUE] : [];
	}

	/**
	 * Le bouton qui écrit, que l'omnibox pose hors de la liste, à la même place pour toutes les intentions
	 * (`UtilOmnibox.renderButton()`) : une ligne de la liste se perdait au bout d'une liste longue.
	 */
	protected static function getWriteResult(array $reading): array {

		return [
			'group' => static::getLabel(),
			'label' => static::getWriteLabel($reading),
			'value' => 'write',
			'detail' => self::getKeptDetail($reading, static::getWriteDetail($reading)),
			'cursor' => TRUE,
			'button' => TRUE,
		];

	}

	/**
	 * Le jour que l'écriture précédente a laissé en jeton se dit repris à côté de ce qui s'écrira : sans cela, une
	 * récolte saisie le lendemain s'écrirait sans bruit au jour de la veille.
	 */
	public static function getKeptDetail(array $reading, string $detail): string {

		if($reading['dateKept'] === FALSE) {
			return $detail;
		}

		// Seul, il ouvre la ligne ; après un détail, il en continue l'énumération.
		return ($detail === '') ? s("Jour repris de la saisie précédente") : $detail.' · '.s("jour repris de la saisie précédente");

	}

	/**
	 * « de courgette », « d'ail » : l'élision devant une voyelle, pas devant un h. Le nom d'une espèce se dit en
	 * minuscule dans la phrase ; un nom que la structure a écrit elle-même, celui d'un produit, se redit tel quel
	 * (`$lower` à FALSE) : « de Laitue Salade ».
	 */
	public static function of(string $name, bool $lower = TRUE): string {

		if($lower) {
			$name = self::lower($name);
		}

		$first = \Normalizer::normalize(mb_strtolower(mb_substr($name, 0, 1)), \Normalizer::FORM_D)[0];

		return in_array($first, ['a', 'e', 'i', 'o', 'u', 'y'], TRUE) ? s("d'{value}", $name) : s("de {value}", $name);

	}

	private static function lower(string $name): string {
		return mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
	}

	protected static function getPlantIcon(\plant\Plant $ePlant): ?string {
		return ($ePlant->empty() or $ePlant['fqn'] === NULL) ? NULL : \plant\PlantUi::getVignetteHref($ePlant['fqn']);
	}

}
?>
