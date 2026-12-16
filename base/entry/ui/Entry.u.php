<?php
namespace entry;

/**
 * Le champ de saisie à l'écran : le champ du menu, et ce que chaque lecture renvoie à `entry.js`.
 *
 * Le champ est une omnibox (`main\OmniboxUi`) alimentée par `/entry/entry:read`. Les suggestions portent
 * leur nature dans leur valeur (`intention:harvest`, `plant:<id>`, `object:<id>`, `cultivation:<id>`,
 * `task:<id>`, `all`, `write`) : `entry.js` s'en sert pour poser le jeton, la réponse à la question ou
 * l'écriture.
 */
class EntryUi {

	use \Notifiable;

	/**
	 * D'où part la pastille d'une écriture : la ligne de confirmation de la liste, dans le champ qui écrit. Une
	 * page en porte plusieurs, les cases d'un jour de récolte avec celui du menu : `entry.js` marque celui qui
	 * poste (`data-entry-sending`).
	 */
	const string TOAST_FROM = '.entry-field[data-entry-sending] .util-omnibox-item[data-value="write"]';

	/**
	 * La pastille d'une écriture remplace celle de l'écriture précédente, sauf si son « Annuler » a déjà été
	 * cliqué (`Lime.Alert.showToast()`, option `key`, décidé le 2026-10-26). Celle d'une annulation n'en porte pas : elle
	 * retirerait la pastille d'une autre écriture, encore annulable.
	 */
	const string TOAST_KEY = 'entry-write';

	public function __construct() {

		\Asset::css('entry', 'entry.css');
		\Asset::js('entry', 'entry.js');

		// Un fichier glissé sur le champ se dépose comme dans une zone util-drop (`EntryAttach`).
		\Asset::js('main', 'drop.js');

	}

	/**
	 * Le champ de saisie, dans le panneau du « + » (`getCreate()`). Il n'a pas de jeton de verbe : la phrase dit ce
	 * qu'elle saisit, ou se lit en récolte (`EntryLib::readImplicit()`). Il ne propose rien au repos : les vignettes
	 * au-dessus de lui portent les gestes, et règlent sa liste (`EntryCreate.choose()`).
	 */
	public function getMenu(\structure\Structure $eStructure): string {

		/** @var class-string<IntentionUi> $ui */
		$chips = array_merge(...array_map(fn(string $ui) => $ui::getChips(), array_values(self::getIntentions())));

		return $this->getField(
			['id' => 'entry-menu'],
			[
				'structure' => $eStructure['id'],
			],
			s("Saisir…"),
			'entry-omnibox',
			array_values(array_unique($chips)),
			fullscreenBottom: TRUE,
			restart: FALSE,
			aside: TRUE
		);

	}

	/**
	 * Le « + » qui ferme la rangée des univers, et son éventail : un rond par vignette, à la couleur de son intention et rangés pour
	 * l'univers de l'écran (`EntrySetting::CREATE_ORDER`), autour du « + » qui l'ouvre. Un rond pose son verbe dans le
	 * champ (`$field`) ou propose les intentions qu'il ouvre (`EntryCreate.choose()`), ou il est le lien de son geste
	 * (`$gestures`, `StructureTemplate::getGestures()`). Un geste sans vignette n'est pas dans l'éventail.
	 *
	 * Le champ vit dans un déroulant, qui s'ouvre après le choix en haut de la page, centré à droite de la nav, quand
	 * la nav est en colonne (`EntryCreate.center()`) ; ailleurs il part en plein écran en bas. Il est vide sur l'écran
	 * qui le rend lui-même. L'éventail se pose à l'ouverture, en colonne au-dessus de la case de la barre du téléphone
	 * (`getCreateBar()`, `EntryCreate.drawList()`) et sous le « + » de la rangée ou de la tête de la colonne
	 * (`EntryCreate.drawListBelow()`).
	 *
	 * `$allowed` est la liste des intentions que le membre peut écrire (`EntryLib::getAllowed()`), `$order` les clés
	 * des intentions et des gestes, rangées pour l'univers de l'écran (`EntryLib::sortCreate()`) : celles qui n'ont
	 * pas de vignette s'y ignorent.
	 */
	public function getCreate(array $gestures, array $allowed, array $order, string $field): string {

		$h = '<div class="entry-create">';

			$h .= '<a class="structure-nav-section structure-nav-section-entry entry-create-button" data-entry-create data-dropdown-id="entry-create">';
				$h .= '<span class="structure-nav-section-icon btn-primary">'.\Asset::icon('plus-lg').'</span>';
				$h .= '<span class="structure-nav-section-label">'.self::getCreateLabel().'</span>';
			$h .= '</a>';

			$h .= '<div class="dropdown-list entry-create-list" data-dropdown-id="entry-create-list" data-dropdown-keep>';
				$h .= $field;
			$h .= '</div>';

			$h .= '<div class="util-sheet entry-fan" hidden>';
				$h .= '<div class="util-sheet-scrim" data-entry-create-close></div>';
				$h .= '<div class="entry-fan-parts">';

					foreach(self::getVignettes($gestures, $allowed, $order) as $key => $vignette) {
						$h .= '<a class="entry-fan-part entry-fan-'.$key.'" '.attrs($vignette['attributes']).'>';
							$h .= '<span class="entry-fan-round">'.\Asset::icon($vignette['icon']).'</span>';
							$h .= '<span class="entry-fan-word">'.$vignette['label'].'</span>';
						$h .= '</a>';
					}

				$h .= '</div>';
				$h .= '<a class="entry-fan-heart" data-entry-create-close>'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les vignettes de l'éventail, par clé et dans l'ordre de `$order` : une par intention qui en a une
	 * (`IntentionUi::getVignette()`) et ouvre au moins un verbe permis (`$allowed`), avec le verbe qu'elle pose
	 * (`data-intention`) ou, quand elle en ouvre plusieurs, la liste qu'elle propose (`data-intentions`), et une par
	 * geste qui en déclare une (`vignette`), lien vers son écran.
	 */
	public static function getVignettes(array $gestures, array $allowed, array $order): array {

		$intentions = self::getIntentions();

		$vignettes = [];

		/** @var class-string<IntentionUi> $ui */
		foreach($intentions as $intention => $ui) {

			$vignette = $ui::getVignette();

			if($vignette === NULL) {
				continue;
			}

			$vignette += ['intentions' => [$intention]];

			$opened = array_values(array_intersect($vignette['intentions'], $allowed));

			if($opened === []) {
				continue;
			} else if(count($opened) === 1) {
				$attributes = ['data-intention' => $opened[0]];
			} else {

				$suggestions = [];

				foreach($opened as $intentionOpened) {

					/** @var class-string<IntentionUi> $ui */
					$ui = $intentions[$intentionOpened];

					// L'état que promet le libellé voyage avec l'intention (`EntryField.pick()`).
					$status = $ui::getVignetteStatus();

					$suggestions[] = [
						'group' => $vignette['label'],
						'label' => $ui::getVignetteLabel(),
						'value' => 'intention:'.$intentionOpened.(($status === NULL) ? '' : ':'.$status),
					];

				}

				$attributes = ['data-intentions' => json_encode($suggestions)];

			}

			$vignettes[$intention] = ['label' => $vignette['label'], 'icon' => $vignette['icon'], 'attributes' => $attributes];

		}

		foreach($gestures as $entries) {

			foreach($entries as $key => $gesture) {

				if(array_key_exists('vignette', $gesture)) {
					$vignettes[$key] = $gesture['vignette'] + ['attributes' => ['href' => $gesture[2]]];
				}

			}

		}

		$sorted = [];

		foreach($order as $key) {

			if(array_key_exists($key, $vignettes)) {
				$sorted[$key] = $vignettes[$key];
			}

		}

		return $sorted;

	}

	public static function getCreateLabel(): string {
		return s("Saisir");
	}

	/**
	 * La case du « + » dans la barre du téléphone, la dernière, comme le « + » qui ferme la rangée des univers aux
	 * autres largeurs, qui ouvre l'éventail (`getCreate()`). L'un et l'autre ont le dessin d'un univers, jeton et
	 * libellé, le jeton en carré.
	 */
	public function getCreateBar(): string {

		$h = '<a class="structure-nav-section structure-nav-section-entry" data-entry-create>';
			$h .= '<span class="structure-nav-section-icon btn-primary">'.\Asset::icon('plus-lg').'</span>';
			$h .= '<span class="structure-nav-section-label">'.self::getCreateLabel().'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * Le champ dans la case d'un jour de récolte du planning, à la place de la quantité, de l'unité et de
	 * l'horloge : la série, le jour et le couple variété · calibre de la ligne y sont posés sans être dits, et
	 * voyagent avec chaque lecture (`cell`, `EntryLib::getCell()`). Il ne lit que la récolte, « 12 kg » suffit.
	 * Une page en porte un par case : il n'a pas d'id, `entry.js` le tient par sa classe. Après une écriture, il
	 * émet `entryWrite` depuis la case, et l'événement remonte jusqu'au document (`EntryField.send()`).
	 * `$part` dit la case d'une part de la série, dont le couple est fixé même vide : la part « Non spécifiée »
	 * poste le même couple que la case de la série entière, et seul ce drapeau les distingue.
	 */
	public function getHarvestCell(\structure\Structure $eStructure, \series\Cultivation $eCultivation, string $date, \plant\Variety $eVariety = new \plant\Variety(), \plant\Size $eSize = new \plant\Size(), bool $part = FALSE): string {

		$body = [
			'structure' => $eStructure['id'],
			'cell[cultivation]' => $eCultivation['id'],
			'cell[date]' => $date,
			'cell[variety]' => $eVariety->empty() ? '' : $eVariety['id'],
			'cell[harvestSize]' => $eSize->empty() ? '' : $eSize['id'],
		];

		if($part) {
			$body['cell[part]'] = 1;
		}

		return $this->getField(
			['class' => 'entry-cell'],
			$body,
			QuantityComplementUi::getBlankPlaceholder(),
			NULL,
			HarvestIntentionUi::getChips(),
			searchIcon: FALSE,
			scroll: TRUE
		);

	}

	/**
	 * Le champ, dans son enveloppe (`$attributes`), qui porte ce qu'il dit quand une écriture ne rend pas de
	 * réponse lisible (`EntryField.lost()`) : la base a pu la valider avant l'erreur.
	 * `$scroll` garde au champ sa largeur quels que soient ses jetons (`util-omnibox-scroll`), pour une case qui ne
	 * doit pas élargir sa colonne. `$fullscreenBottom` est celui du panneau du « + » : là où la nav est en bas, le champ y prend
	 * l'écran en restant sous le pouce ; ailleurs, et pour tout autre champ, il reste en place. `$restart` est la croix
	 * qui recommence la phrase, jetons compris (`util-omnibox-restart`) : celle d'une case, qui ne porte qu'une
	 * récolte. Sans elle, la croix n'efface que la frappe et les jetons gardent la leur (`util-omnibox-typing`,
	 * `EntryField.clearTyping()`) : une vente commencée ne se perd pas d'un clic. `$aside` range l'aperçu de la phrase
	 * et le bouton qui l'écrit à côté de la liste, et met le titre des familles à gauche de leurs choix : la liste du
	 * panneau a la place d'une colonne de titres, celle d'une case n'a que la largeur d'un champ.
	 */
	private function getField(array $attributes, array $body, string $placeholder, ?string $id, array $chips, bool $searchIcon = TRUE, bool $scroll = FALSE, bool $fullscreenBottom = FALSE, bool $restart = TRUE, bool $aside = FALSE): string {

		$attributes['data-lost-write'] = s("La saisie a pu être enregistrée malgré l'erreur. Vérifiez la page, rechargée, avant de la refaire.");

		// Le libellé du jeton de chaque verbe, qu'un geste ou la liste des verbes pose (`EntryField.getIntentionToken()`).
		$attributes['data-intention-tokens'] = json_encode(array_map(fn(string $ui) => $ui::getToken(), self::getIntentions()));

		// Les liaisons, que la lecture retire des mots en attente et qu'un choix retire du texte avec eux (`EntryField.withoutPending()`).
		$attributes['data-links'] = json_encode(EntrySetting::LINKS);

		// Ce que le champ dit d'un geste qu'il ne suit pas (`UtilOmnibox.say()`) : Entrée devant plusieurs choix ou des
		// noms proches seuls, Échap, la flèche ou l'espace libre du plein écran devant une saisie en cours. Les noms
		// proches se reconnaissent à leur famille.
		$attributes['data-entry-say'] = json_encode([
			'several' => s("Plusieurs choix possibles, choisissez dans la liste."),
			'close' => s("Aucun nom ne correspond exactement. Choisissez un nom proche dans la liste."),
			'escape' => s("Saisie en cours. Échap de nouveau pour fermer sans l'enregistrer."),
			'back' => s("Saisie en cours. Touchez de nouveau pour fermer sans l'enregistrer."),
			'closeGroup' => self::getCloseGroup(),
		]);

		$h = '<div '.attrs($attributes).'>';

			$h .= \main\OmniboxUi::get(
				suggestionsUrl: '/entry/entry:read',
				suggestionsBody: $body,
				placeholder: $placeholder,
				id: $id,
				class: 'entry-field',
				fullscreen: $fullscreenBottom,
				fullscreenBottom: $fullscreenBottom,
				chips: $chips,
				searchIcon: $searchIcon,
				chipsExplicit: TRUE,
				scroll: $scroll,
				restart: $restart,
				typing: ($restart === FALSE),
				aside: $aside,
				familyAside: $aside
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'accueil : l'écriture et l'annulation depuis le champ du « + » y redessinent les blocs
	 * qu'elles changent (`HomeLib::getChange()`), d'après ceux que la page montre au moment de poster
	 * (`EntryField.setContext()`), et dont l'id porte le préfixe donné ici.
	 */
	public function getHomeContext(): string {

		return '<div id="entry-context" '.attr('data-origin', 'dashboard').' '.attr('data-block', \dashboard\DashboardUi::getBlockId('')).'></div>';

	}

	/**
	 * L'écran de chaque intention, par clé, en miroir de `EntryLib::getIntentions()` : celui d'une intention
	 * publique porte le nom de sa classe du moteur (`HarvestIntentionLib` pour `HarvestIntentionUi`), celui
	 * d'une intention déclarée par un package fermé vient de son observateur d'écran, sous la même garde.
	 * La présentation ne lit pas le registre du moteur : elle reçoit ses données, pas ses appels.
	 */
	public static function getIntentions(): array {

		$intentions = array_map(fn(string $class) => substr($class, 0, -3).'Ui', EntrySetting::INTENTIONS);

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return $intentions;
		}

		return $intentions + array_merge(...self::notify('getIntentions'));

	}

	/**
	 * Ce qu'une écriture ou une annulation de la production dit aux écrans que sa réponse ne réécrit pas,
	 * dans l'événement `entryWrite` ou `entryCancel` d'`entry.js` (`IntentionUi::getWriteEvent()`). Un
	 * temps seul n'a ni récolte, ni quantité, ni unité. Une intervention n'a d'espèce obligatoire que pour une
	 * récolte (`Task::properties()`, `plant`) : un désherbage peut n'en porter aucune.
	 */
	public static function getEvent(\structure\Structure $eStructure, \series\Task $eTask, string $date, \series\Harvest $eHarvest = new \series\Harvest(), ?float $quantity = NULL, ?string $unit = NULL): array {

		return [
			'structure' => $eStructure['id'],
			'harvest' => $eHarvest->empty() ? NULL : $eHarvest['id'],
			'task' => $eTask['id'],
			'cultivation' => $eTask['cultivation']->empty() ? NULL : $eTask['cultivation']['id'],
			'plant' => $eTask['plant']->empty() ? NULL : $eTask['plant']['id'],
			'date' => $date,
			'quantity' => $quantity,
			'unit' => $unit,
		];

	}

	/**
	 * « Annuler » sur la pastille d'une écriture : le délégué `[data-entry-cancel]` d'`entry.js` le
	 * poste à `doCancel`. La semaine et la parcelle ne sont pas figées ici : la pastille survit à une
	 * navigation ajax, qui ne remplace que `main`, et `cancel()` les lit sur la page affichée au
	 * moment du clic. Le message d'une réponse illisible voyage avec le lien pour la même raison.
	 *
	 * `$undo` est ce que l'intention a posé pour l'annulation (`afterCommit()`) : l'intention qui annule
	 * (`intention`) et le jeton de son ticket (`ticket`). Le délégué poste à l'adresse de cette intention.
	 */
	public static function getUndo(\structure\Structure $eStructure, array $undo): array {

		$attributes = [
			'href' => '#',
			'data-entry-cancel' => self::getIntentions()[$undo['intention']]::getCancelUrl(),
			'data-lost' => s("L'annulation a pu être enregistrée malgré l'erreur. Vérifiez la page, rechargée, avant de recommencer."),
			'post-structure' => $eStructure['id'],
		];

		foreach($undo as $name => $value) {
			$attributes['post-'.$name] = $value;
		}

		return [
			'label' => s("Annuler"),
			'attributes' => $attributes,
		];

	}

	/**
	 * Les suggestions d'une lecture, au format de `UtilOmnibox` : les intentions tant que le verbe
	 * manque, le refus s'il y en a un, puis celles de l'intention (`IntentionUi::getResults()`).
	 *
	 * `$cElement` et `$intentions` arrivent déjà filtrés par les mots en attente
	 * (`EntryLib::findObjects()`, `EntryLib::findIntentions()`).
	 *
	 * Un mot en frappe que les objets continuent tous de la même façon (`EntryLib::getCompletion()`) se
	 * complète par la première ligne : au doigt, il n'y a ni Tab ni flèche.
	 *
	 * `$receipt` dit que le champ montre le ticket de la phrase à côté de sa liste (`IntentionUi::getReceipt()`).
	 *
	 * `$attach` est ce que l'intention lue fait d'un fichier reçu d'ailleurs (`IntentionLib::getAttach()`), que la
	 * liste propose en tête à l'étape qui l'appelle (`IntentionUi::hasAttach()`).
	 *
	 * `$typed` dit que le champ porte une frappe, qui efface sa question au repos : la liste la redit alors en tête.
	 * Une lecture hors du champ n'a pas de question au repos à ménager, d'où `TRUE` par défaut.
	 *
	 * `$search` est ce que la phrase sans verbe trouve chez les autres intentions (`EntryLib::search()`), qui suit ce
	 * que propose celle qu'elle a prise, ou prend sa place, et `$cElementClose` les objets aux noms proches de la
	 * frappe quand aucun ne la continue (`EntryLib::findClose()`).
	 *
	 * `$retyped` est la valeur du jeton d'un article rouvert qui ne se retire plus par sa croix, que le champ du
	 * téléphone ne montre pas : seule alors la liste propose son retrait, et seulement sous la ligne qui porte la même
	 * valeur, pas sous un autre produit tapé à sa place.
	 */
	public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, array $intentions, \Collection $cAction = new \Collection(), ?array $completion = NULL, bool $receipt = FALSE, ?string $attach = NULL, bool $typed = TRUE, array $search = ['families' => [], 'close' => FALSE], \Collection $cElementClose = new \Collection(), ?int $retyped = NULL): array {

		if($reading['intention'] === NULL) {

			$resultsIntention = [];

			foreach($intentions as $intention) {
				$resultsIntention[] = ['group' => s("Saisir"), 'label' => self::getIntentionLabel($intention), 'value' => 'intention:'.$intention];
			}

			// Sous le refus d'un mot inconnu, ses noms proches passent devant les intentions, que le refus propose toutes
			// pour repartir d'un verbe.
			if($reading['refusal'] !== NULL) {
				$results = array_merge([self::getRefusalResult($reading)], self::getSearchResults($eStructure, $search), $resultsIntention);
			} else {
				$results = self::withSearch($eStructure, $resultsIntention, $search);
			}

			return self::withNothing($results, $reading, s("Saisir"));

		}

		/** @var class-string<IntentionUi> $ui */
		$ui = self::getIntentions()[$reading['intention']];

		// Un refus prend la place de la ligne qui écrirait, dès la frappe : Entrée n'a rien à prendre. Ce
		// que le champ ne sait pas corriger se corrige ailleurs, par les liens que l'intention ajoute, ou par ce que
		// les autres intentions trouvent : « courges et pot », refusé en récolte, est le début d'un produit.
		if($reading['refusal'] !== NULL) {
			return self::withSearch($eStructure, array_merge([self::getRefusalResult($reading)], self::getCloseResults($eStructure, $reading, $cElementClose), $ui::getRefusalResults($eStructure, $reading)), $search, TRUE);
		}

		$results = array_merge($ui::getResults($eStructure, $reading, $cElement, $cAction), self::getCloseResults($eStructure, $reading, $cElementClose));

		// `retyped` est une clé facultative d'un résultat, comme `receipt`, que seul le retrait de l'article rouvert porte,
		// avec la valeur du jeton de la ligne qu'il retire.
		$results = array_values(array_filter($results, fn(array $result) => (
			($result['retyped'] ?? NULL) === NULL or
			$result['retyped'] === $retyped
		)));

		// Le ticket montre ce qui est validé : la liste ne le redit pas à côté de lui. `receipt` est une clé facultative
		// d'un résultat, comme `cursor` ou `done`, que seules les lignes reprises par le ticket portent.
		if($receipt) {

			$results = array_values(array_filter($results, fn(array $result) => ($result['receipt'] ?? FALSE) === FALSE));

			// Le détail du bouton résume ce que le ticket détaille : à côté de lui, il ne garde que le jour repris, qu'un
			// ticket ne dit pas. Sans jour repris, la clé part : l'omnibox dessine une ligne pour un détail vide.
			if($ui::getReceipt($reading) !== NULL) {

				foreach($results as $key => $result) {

					if(($result['value'] ?? NULL) === 'write') {

						$detail = $ui::getKeptDetail($reading, '');

						if($detail === '') {
							unset($results[$key]['detail']);
						} else {
							$results[$key]['detail'] = $detail;
						}

					}

				}

			}

		}

		// Ce que la phrase attend encore se dit en tête de liste, en ligne muette que rien ne choisit, quand le champ
		// ne le dit plus : sa question au repos s'efface à la première frappe. Champ vide, la ligne redoublait la
		// question et se prenait pour le geste qui y répond (décidé le 2026-11-03). Pas dans la case vide non plus,
		// dont la liste ne s'ouvre qu'à la première frappe (`HarvestIntentionLib::setChips()`). Un jour commencé,
		// le « le » que pose « Autre jour », retient la phrase quel que soit ce qu'elle a déjà dit : c'est lui qu'elle
		// attend (`incomplete`, `EntryLib::readText()`). Seul le jour se pose ainsi par une puce et reste en suspens,
		// une durée commencée propose ses choix (`DurationComplementLib::TYPING`).
		$awaited = (
			$typed and
			self::getStep($reading) === $ui::getAwaitedStep() and
			$reading['blank'] === FALSE
		) ? (($reading['incomplete'] === 'date') ? DateComplementUi::getQuestion() : $ui::getAwaited($reading)) : NULL;

		if($awaited !== NULL) {

			array_unshift($results, [
				'group' => $ui::getLabel(),
				'label' => $awaited,
				'notice' => TRUE,
			]);

		}

		// Au-dessus de tout ce que l'étape propose, dans sa propre famille : l'import est une autre façon de faire la
		// même saisie, pas une réponse à la question posée. Entrée la saute (`explicit`, `UtilOmnibox.enter()`) et ne
		// fait pas choisir un fichier à qui attend un client ; la souris, le doigt et les flèches l'atteignent.
		if($attach !== NULL and $ui::hasAttach($reading)) {
			array_unshift($results, $ui::getAttach($eStructure, $attach) + ['explicit' => TRUE]);
		}

		// Un objet nommé, la phrase attend la suite de son intention (une quantité, une série) : ce que les autres
		// intentions trouvent se propose à côté, sans qu'Entrée change d'intention en le prenant.
		return self::withNothing(self::withSearch($eStructure, self::withCompletion($results, $completion), $search, $reading['object']->notEmpty()), $reading, $ui::getLabel());

	}

	/**
	 * Ce que la phrase sans verbe trouve chez les autres intentions vient après ce que propose celle qu'elle a prise
	 * ou après les verbes : Entrée garde la première ligne qu'elle prenait. `$explicit` les soustrait à Entrée
	 * (`UtilOmnibox.enter()`) ; la souris, le doigt et les flèches les atteignent.
	 */
	private static function withSearch(\structure\Structure $eStructure, array $results, array $search, bool $explicit = FALSE): array {

		$resultsSearch = self::getSearchResults($eStructure, $search);

		if($explicit) {
			$resultsSearch = array_map(fn(array $result) => ['explicit' => TRUE] + $result, $resultsSearch);
		}

		return array_merge($results, $resultsSearch);

	}

	/**
	 * Les suggestions de `EntryLib::search()`, une famille par intention, sous le nom de l'intention, chacune rendue
	 * par l'écran de l'intention comme sa liste d'objets. Sa valeur porte devant elle l'intention que son choix pose
	 * (`search:`, `EntryField.pick()`). Les noms proches se rangent ensemble, chacun suivi de l'intention qu'il ouvre,
	 * et Entrée n'en prend aucun (`explicit`, `UtilOmnibox.enter()`) : une faute ne se corrige pas sans qu'on ait vu
	 * le nom.
	 */
	private static function getSearchResults(\structure\Structure $eStructure, array $search): array {

		$results = [];

		foreach($search['families'] as $family) {

			/** @var class-string<IntentionUi> $ui */
			$ui = self::getIntentions()[$family['intention']];

			// Les objets avant les lignes : un client se compte par unités quand des produits se comptent par dizaines,
			// et la liste coupée au bout de la famille ne doit pas le cacher derrière eux.
			$found = $family['cElement']->notEmpty() ? $ui::getResults($eStructure, $family['reading'], $family['cElement'], new \Collection()) : [];
			$found = array_merge($found, $ui::getSearchedLineResults($family['cElementSearched']));

			foreach($found as $result) {

				$result['group'] = $search['close'] ? self::getCloseGroup() : $ui::getLabel();
				$result['value'] = 'search:'.$family['intention'].':'.$result['value'];

				if($search['close']) {
					$result['detail'] = mb_strtolower($ui::getLabel());
					$result['explicit'] = TRUE;
				}

				$results[] = $result;

			}

		}

		return $results;

	}

	/**
	 * Les objets aux noms proches de la frappe, dans l'intention qu'elle a prise, sous la liste vide ou le refus du
	 * nom qu'aucun objet ne porte : chacun se propose comme dans sa liste, aucun ne se choisit seul, pas même à
	 * Entrée (`explicit`).
	 */
	private static function getCloseResults(\structure\Structure $eStructure, array $reading, \Collection $cElementClose): array {

		if($cElementClose->empty()) {
			return [];
		}

		$results = self::getIntentions()[$reading['intention']]::getResults($eStructure, $reading, $cElementClose, new \Collection());

		foreach($results as $position => $result) {
			$results[$position]['group'] = self::getCloseGroup();
			$results[$position]['explicit'] = TRUE;
		}

		return $results;

	}

	public static function getCloseGroup(): string {
		return s("Noms proches");
	}

	/**
	 * Une frappe à laquelle rien ne répond le dit, au lieu d'une liste qui ne s'ouvre pas : le mot peut encore
	 * se finir, ce n'est pas un refus.
	 */
	private static function withNothing(array $results, array $reading, string $group): array {

		if($results !== [] or $reading['pending'] === NULL) {
			return $results;
		}

		return [[
			'group' => $group,
			'label' => s("Rien à proposer pour « {value} ».", $reading['pending']),
			'notice' => TRUE,
		]];

	}

	/**
	 * La ligne qui complète le mot en frappe, en tête de la famille de la première suggestion. Seule dans
	 * sa famille, la suggestion se choisit elle-même et mène plus loin : la ligne la doublerait. Une
	 * complétion n'existe que tant que l'objet manque (`EntryLib::getCompletion()`) : elle ne précède que
	 * des objets.
	 */
	private static function withCompletion(array $results, ?array $completion): array {

		if(
			$completion === NULL or
			count(array_filter($results, fn(array $result) => $result['group'] === ($results[0]['group'] ?? NULL))) < 2
		) {
			return $results;
		}

		array_unshift($results, [
			'group' => $results[0]['group'],
			'label' => $completion['word'].'…',
			'value' => 'completion',
		]);

		return $results;

	}

	public static function getIntentionLabel(string $intention): string {
		return self::getIntentions()[$intention]::getLabel();
	}

	/**
	 * Ce que `entry.js` lit d'une lecture : l'étape, la culture ou l'intervention retenue, les mots que
	 * rien n'a réclamés, la fin du mot en frappe à proposer, le texte du champ au repos et le refus.
	 *
	 * `object` dit l'objet nommé comme son jeton la porterait, avec les mots qui l'ont nommé, `intention` de même
	 * le verbe tapé et `plant` l'espèce qu'une intention lit après son objet. Une réponse choisie pose ce qui est
	 * déjà dit en jetons et retire ces mots du champ (`EntryField.setSaid()`) : le jeton de série prend la place de
	 * l'espèce, que l'écran garde pour la rendre en jeton si la série est retirée. `couple.named` et
	 * `complementsNamed` disent de même, par famille de puces et par complément, les mots que la puce choisie
	 * retire du champ.
	 *
	 * `tokens` redit la phrase en jetons quand l'intention lit des lignes (`IntentionUi::getLines()`) : le
	 * jour dit s'il n'est pas aujourd'hui, le verbe, l'objet, puis une ligne complète par jeton. L'écran les
	 * pose à la place des siens quand on choisit l'objet d'une ligne, et la frappe garde `rest` : le jeton
	 * choisi vient après les lignes qu'il suit. Le jour tapé devient le jeton du jour, sans quoi il partirait
	 * avec la frappe que les jetons remplacent.
	 *
	 * `receipt` est le ticket de la phrase, quand le champ le montre (`$receipt`, `IntentionUi::getReceipt()`), que
	 * le champ garde tel qu'il est quand `receiptKept` le dit (`IntentionUi::keepsReceipt()`), et
	 * `pad` le pavé de l'article en cours, quand le champ en tient un (`$pad`, `IntentionUi::getPad()`).
	 *
	 * `hint` est ce que la phrase attend à la suite de la frappe (`EntryLib::getHint()`), que le champ montre en
	 * grisé comme la fin d'un mot, et ne prend que lorsqu'il le dit (`takable`).
	 *
	 * `searched` dit, par intention où le champ vide a trouvé quelque chose (`EntryLib::search()`), les mots qui
	 * l'ont cherché, que son choix retire du champ comme ceux d'une réponse.
	 *
	 * `user` est l'id de la personne dont l'écriture poserait le temps, `NULL` tant que la lecture ne le sait pas :
	 * le champ retire le jeton « Par » d'une autre (`EntryField.load()`).
	 */
	public static function getEntry(array $reading, ?array $completion = NULL, bool $receipt = FALSE, bool $pad = FALSE, ?array $hint = NULL, array $search = ['families' => [], 'close' => FALSE]): array {

		$step = self::getStep($reading);

		// L'intervention qu'un temps ajoute au planning n'a pas encore d'id : sa réponse se dit par sa culture, ou
		// par l'espèce de « Hors série ». Hors de Culture, elle n'a ni l'une ni l'autre et rien ne se répond.
		$added = ($reading['task']->notEmpty() and $reading['task']->exists() === FALSE);

		$entry = [
			'step' => $step,
			'cultivation' => $reading['cultivation']->empty() ? NULL : $reading['cultivation']['id'],
			'task' => $reading['task']->exists() ? $reading['task']['id'] : NULL,
			'addCultivation' => ($added and $reading['task']['cultivation']->notEmpty()) ? $reading['task']['cultivation']['id'] : NULL,
			'addNoSeries' => ($added and $reading['task']['cultivation']->empty() and $reading['task']['plant']->notEmpty()) ? $reading['task']['plant']['id'] : NULL,
			'pending' => $reading['pending'],
			'searched' => [],
			'typingPrefix' => $reading['typingPrefix'],
			'completion' => ($completion === NULL) ? NULL : $completion['suffix'],
			'hint' => ($hint === NULL) ? NULL : match($hint['complement']) {
				'crateWeight' => CrateWeightComplementUi::getHint($hint),
			},
			'intention' => NULL,
			'object' => NULL,
			'plant' => NULL,
			'complementsNamed' => array_map(fn(array $words) => ($words === []) ? NULL : implode(' ', $words), $reading['complementsNamed']),
			'couple' => ($reading['couple'] === NULL) ? NULL : [
				'named' => array_map(fn(array $words) => implode(' ', $words), $reading['couple']['named']),
			],
			'outcome' => $reading['outcome'],
			'placeholder' => self::getPlaceholder($reading, $step),
			'refusal' => ($reading['refusal'] === NULL) ? NULL : self::getRefusal($reading),
			'tokens' => NULL,
			'rest' => NULL,
			'days' => NULL,
			'user' => $reading['eUser']->empty() ? NULL : $reading['eUser']['id'],
			'receipt' => NULL,
			'receiptKept' => FALSE,
			'pad' => NULL,
		];

		foreach($search['families'] as $family) {
			$entry['searched'][$family['intention']] = $family['reading']['pending'];
		}

		if($reading['intention'] === NULL) {
			return $entry;
		}

		/** @var class-string<IntentionUi> $ui */
		$ui = self::getIntentions()[$reading['intention']];

		$entry['days'] = $ui::getDays($reading);
		$entry['receipt'] = $receipt ? $ui::getReceipt($reading) : NULL;
		$entry['receiptKept'] = ($receipt and $ui::keepsReceipt($reading));
		$entry['pad'] = $pad ? $ui::getPad($reading) : NULL;

		if($reading['verb'] !== []) {

			$entry['intention'] = [
				'value' => $reading['intention'],
				'label' => $ui::getToken(),
				'named' => implode(' ', $reading['verb']),
			];

		}

		if($reading['plant']->notEmpty()) {

			$entry['plant'] = [
				'value' => $reading['plant']['id'],
				'label' => $reading['plant']['name'],
				'icon' => ($reading['plant']['fqn'] === NULL) ? NULL : \plant\PlantUi::getVignetteHref($reading['plant']['fqn']),
				'named' => implode(' ', $reading['plantNamed']),
			];

		}

		if($reading['named'] !== NULL) {

			$eElement = $reading['object'];

			$entry['object'] = [
				'value' => $eElement['id'],
				'label' => $eElement['name'],
				'icon' => $ui::getObjectIcon($eElement),
				'named' => implode(' ', $reading['named']),
			];

			$lines = $ui::getLines($reading);

			if($lines !== NULL) {

				$entry['tokens'] = [];

				if($reading['date'] !== \Clock::date()) {
					$entry['tokens'][] = ['group' => 'date', 'value' => $reading['date'], 'label' => DateComplementUi::getToken($reading['date']), 'icon' => NULL];
				}

				$entry['tokens'][] = ['group' => 'intention', 'value' => $reading['intention'], 'label' => $ui::getLabel(), 'icon' => NULL];
				$entry['tokens'][] = ['group' => 'object', 'value' => $entry['object']['value'], 'label' => $entry['object']['label'], 'icon' => $entry['object']['icon']];

				foreach($lines['tokens'] as $token) {
					$entry['tokens'][] = ['group' => 'line'] + $token;
				}

				$entry['rest'] = $lines['rest'];

			}

		}

		return $entry;

	}

	/**
	 * L'étape de la saisie : ce qui manque d'abord. Une fois l'objet résolu, l'intention dit ce qu'elle
	 * attend (`IntentionUi::getAwaitedStep()`) : la récolte une quantité, le temps une durée.
	 */
	public static function getStep(array $reading): string {

		if($reading['intention'] === NULL) {
			return 'intention';
		} else if($reading['object']->empty()) {
			return 'object';
		} else if($reading['question'] !== NULL) {
			return 'question';
		} else if($reading['outcome'] === EntryLib::WRITE) {
			return 'write';
		} else {
			return self::getIntentions()[$reading['intention']]::getAwaitedStep();
		}

	}

	/**
	 * Le refus en ligne à lire, à l'encre des questions et non en alerte : il dit ce qui manque, et les lignes qui
	 * le suivent mènent au geste qui le lève (décidé le 26/10).
	 */
	private static function getRefusalResult(array $reading): array {

		$group = ($reading['intention'] === NULL) ? NULL : self::getIntentions()[$reading['intention']]::getStateGroup($reading);

		return [
			'group' => $group ?? s("À corriger"),
			'label' => self::getRefusal($reading),
			'notice' => TRUE,
		];

	}

	/**
	 * Le refus, dit par l'intention quand il porte sur ce qu'elle seule sait (le jour, l'objet daté, le mot
	 * en trop), par le complément ou par la lecture sinon. Sans intention, la phrase n'a qu'un refus, le mot
	 * que la saisie ne connaît pas (`EntryLib::readUnknown()`).
	 */
	public static function getRefusal(array $reading): string {

		$refusal = $reading['refusal'];

		if($reading['intention'] === NULL) {
			return self::getUnknownRefusal($refusal);
		}

		return self::getIntentions()[$reading['intention']]::getRefusal($reading) ?? match($refusal['reason']) {
			'object' => self::getUnknownRefusal($refusal + ['intentions' => [$reading['intention']]]),
			'duration' => DurationComplementUi::getRefusal(),
			'minutes' => DurationComplementUi::getMinutesRefusal(),
			'untracked' => DurationComplementUi::getUntrackedRefusal(),
			'whole' => UnitComplementUi::getWhole($refusal['unit']),
			'date' => DateComplementUi::getInvalid(),
			'week' => WeekComplementUi::getInvalid(),
			'cell' => s("Cette case ne saisit que la récolte de sa série."),
			'cellSeries' => s("Cette série ne se récolte pas ce jour-là."),
			'cellDate' => s("Pour un autre jour, saisissez dans sa colonne."),
		};

	}

	/**
	 * Le mot que la saisie ne connaît pas, dit par ce que connaissent les intentions que le membre peut écrire :
	 * celui qui ne vend pas n'a pas de client à chercher.
	 */
	private static function getUnknownRefusal(array $refusal): string {

		$kinds = [];

		foreach(array_intersect_key(self::getIntentions(), array_flip($refusal['intentions'])) as $ui) {
			/** @var class-string<IntentionUi> $ui */
			$kinds[] = $ui::getKnownKind();
		}

		$known = implode(' ', array_filter(['plant', 'action', 'customer'], fn(string $kind) => in_array($kind, $kinds, TRUE)));

		return match($known) {
			'plant action customer' => s("Aucune espèce, intervention ou client ne s'appelle « {value} ».", $refusal['value']),
			'plant action' => s("Aucune espèce ou intervention ne s'appelle « {value} ».", $refusal['value']),
			'plant customer' => s("Aucune espèce ou client ne s'appelle « {value} ».", $refusal['value']),
			'action customer' => s("Aucune intervention ou client ne s'appelle « {value} ».", $refusal['value']),
			'plant' => s("Aucune espèce ne s'appelle « {value} ».", $refusal['value']),
			'action' => s("Aucune intervention ne s'appelle « {value} ».", $refusal['value']),
			'customer' => s("Aucun client ne s'appelle « {value} ».", $refusal['value']),
		};

	}

	private static function getPlaceholder(array $reading, string $step): string {

		if($step === 'intention') {
			return s("Que saisir ?");
		}

		return self::getIntentions()[$reading['intention']]::getPlaceholder($reading, $step);

	}

}
?>
