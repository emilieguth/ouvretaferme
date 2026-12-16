<?php
namespace journal;

/**
 * Les trames du livre journal : une ventilation enregistrée une fois, qu'un montant et une date
 * suffisent ensuite à transformer en plusieurs écritures (`PatternLib::toOperations()`). Une trame
 * porte ses lignes, qui disent chacune le compte, le sens, la part du montant qu'elle prend et sa
 * TVA, et facultativement une part privée et des tiers qui la font remonter à la saisie.
 *
 * Les lignes voyagent avec la trame, et ne sont pas une ressource à elles seules : leur cohérence se
 * juge sur l'ensemble (`PatternLib::checkLines()`, qui vérifie qu'elles couvrent exactement le
 * montant, qu'une seule prend ce qui reste, que la TVA est admise par les comptes). Écrire une ligne
 * seule laisserait la trame incohérente sans que rien ne le dise.
 *
 * `linesList` remplace la liste entière : une ligne absente du corps est supprimée, une ligne qui
 * porte un `id` connu est modifiée, une ligne sans `id` est créée. C'est ce que fait déjà le
 * formulaire de l'écran (`PatternLib::syncLines()`), et c'est le seul ordre qui garde la ventilation
 * cohérente, puisqu'elle ne se juge qu'au complet. `thirdPartiesList` se remplace de la même façon.
 *
 * Les deux s'écrivent sous ces noms-là et se lisent sous `lines` et `thirdParties`, comme une vente
 * s'écrit avec `productsList` et se lit par ses articles : ce sont des propriétés virtuelles, que le
 * corps de requête porte et qu'aucune colonne ne rend.
 *
 * `used` et `isDefault` sont en lecture seule : le premier est un compteur qu'incrémente
 * l'application de la trame, le second dit qu'elle vient du jeu livré à l'ouverture d'un exercice.
 *
 * ⚠️ Les gestes sur les trames sont inscrits au registre de sécurité par la page qui les porte
 * (`page/pattern.p.php`) et non par le Lib, parce que le jeu livré et une migration appellent le
 * même Lib sans avoir de geste à raconter. Une trame écrite par une clé n'apparaît donc pas au
 * registre, comme n'y apparaissent pas celles du jeu livré.
 */
class Pattern_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list(
			'patternList',
			[
				'?status' => Pattern::getValidator('status')
			]
		);

		$this->read('pattern/{id}');
		$this->create('pattern', $this->getBuild('create'));
		$this->update('pattern/{id}', $this->getBuild('update'));
		$this->delete('pattern/{id}');

		$this->element(
			'journal\Pattern',
			fn() => [
				'id',
				'name', 'document',
				'privateShare', 'privateAccountNumber', 'privateAccountLabel',
				'thirdParties', 'lines',
				'used', 'isDefault', 'status'
			],
			[
				'thirdParties' => fn(\ApiData $data, Pattern $ePattern) => $ePattern['cPatternThirdParty']->getColumnCollection('thirdParty')->getIds(),
				'lines' => fn(\ApiData $data, Pattern $ePattern) => $data->exportCollection($ePattern['cPatternLine'])
			]
		);

		// Déclaré ici et non dans un fichier propre : une ligne n'a pas de route, elle n'est qu'une
		// forme de sortie, et c'est cette déclaration qui la donne à `exportCollection()`.
		$this->element(
			'journal\PatternLine',
			fn() => [
				'id', 'position',
				'accountNumber', 'accountLabel', 'description',
				'type', 'amountMode', 'amountValue', 'amountFixed',
				'vatRate', 'vatCoefficient', 'vatRule'
			]
		);

	}

	/**
	 * Les propriétés d'une ligne que le corps de la requête porte, dans l'ordre où l'écran les poste.
	 * `position` n'y est pas : `PatternLineLib::buildFromInput()` la pose lui-même, d'après l'ordre du
	 * tableau, et l'ordre du calcul ne s'y lit de toute façon pas (`PatternLib::toOperations()`).
	 */
	const LINE_PROPERTIES = [
		'accountNumber', 'accountLabel', 'description',
		'type', 'amountMode', 'amountValue', 'amountFixed',
		'vatRate', 'vatCoefficient', 'vatRule'
	];

	/**
	 * `linesList` et `thirdPartiesList` sont des propriétés virtuelles, dont le contrôle relit le
	 * corps posté : `PatternLineLib::buildFromInput()` y attend les tableaux parallèles indexés que
	 * produit un formulaire (`lineId[]`, `accountNumber[]`, `type[]`…), et
	 * `PatternThirdPartyLib::buildFromInput()` un `thirdParty[]` d'identifiants.
	 *
	 * L'API prend la forme que le JSON sait dire, un objet par ligne et une liste d'identifiants, et
	 * la remet ici sous celle des deux Libs, qui ne changent pas : l'écran et la clé écrivent par le
	 * même chemin, donc les mêmes contrôles.
	 */
	private function getBuild(string $for): \Closure {

		return function(\ApiData $data, array $properties) use ($for) {

			// La copie se prend avant le build, seul moment où l'élément porte encore ses anciennes
			// valeurs. `afterUpdate()` la compare à l'élément écrit pour ne journaliser que ce qui a
			// bougé, comme le fait la page (`page/pattern.p.php`, `doUpdate`).
			if($for === 'update') {
				$data->e['eOld'] = clone $data->e;
			}

			$l = new \PropertyList($for, 'api');

			// Les deux propriétés virtuelles traversent la conversion comme les autres, leur clé du
			// corps portant leur nom : c'est ce qui leur donne le refus en `<propriété>.missing`.
			$body = $this->convertProperties($data, $properties, $l);

			// Le refus d'une clé absente est déjà levé ci-dessus, mais `convertProperties()` ne lève pas :
			// la conversion s'exécute donc sur un corps qui peut ne pas porter la clé, et sur n'importe
			// quelle valeur, le corps étant du JSON arbitraire. Les deux conversions rendent alors des
			// tableaux vides, que les deux Libs lisent comme « aucune ligne » et « aucun tiers ».
			if(in_array('linesList', $properties)) {
				$body += self::getLinesInput($body['linesList'] ?? []);
			}

			if(in_array('thirdPartiesList', $properties)) {
				$body += self::getThirdPartiesInput($body['thirdPartiesList'] ?? []);
			}

			$data->e->build($properties, $body, $l);

		};

	}

	private static function getThirdPartiesInput(mixed $thirdParties): array {

		if(is_array($thirdParties) === FALSE) {
			return ['thirdParty' => []];
		}

		return ['thirdParty' => array_values(array_filter($thirdParties, is_scalar(...)))];

	}

	private static function getLinesInput(mixed $lines): array {

		$input = ['lineId' => []];

		foreach(self::LINE_PROPERTIES as $property) {
			$input[$property] = [];
		}

		if(is_array($lines) === FALSE) {
			return $input;
		}

		$index = 0;

		foreach($lines as $line) {

			if(is_array($line) === FALSE) {
				continue;
			}

			// Une ligne neuve se désigne par 0, comme le fait le formulaire : `buildFromInput()` cherche
			// l'identifiant parmi les lignes existantes et fabrique une ligne quand il n'y est pas.
			$input['lineId'][$index] = $line['id'] ?? 0;

			foreach(self::LINE_PROPERTIES as $property) {

				// Une valeur absente ou nulle se poste vide et non NULL : `buildIndex()` lit NULL comme
				// « champ non posté », et une ligne dont une seule propriété n'est pas construite est
				// écartée sans erreur, ce qui ferait disparaître une ligne au lieu de refuser le corps.
				$input[$property][$index] = $line[$property] ?? '';

			}

			$index++;

		}

		return $input;

	}

	/**
	 * Le registre de sécurité, que la page tient pour les mêmes gestes (`page/pattern.p.php`).
	 *
	 * Il ne peut pas vivre dans `PatternLib`, que `createDefault()` appelle une fois par trame du jeu
	 * livré à l'ouverture d'un exercice, et que `Migrate.l.php` appelle pour retirer les siennes :
	 * ces chemins écrivent sans qu'aucun geste ne soit à raconter.
	 *
	 * `fromOperations` est faux, ce libellé étant celui de la trame déduite d'un groupe d'écritures,
	 * geste qui n'a pas de route.
	 *
	 * ⚠️ L'entrée porte le canal `web` et non `api` : `LogLib::getChannel()` ne distingue que la
	 * ligne de commande, une requête sous jeton étant une requête HTTP comme une autre. La colonne
	 * `securingLog.channel` connaît pourtant la valeur `api`, et `apiLog` attend le numéro de l'appel.
	 * Les remplir demande de savoir depuis `LogLib` qu'un jeton porte la requête, ce qui se décide
	 * pour toutes les routes à la fois et non ici.
	 */
	public function afterCreate(\ApiData $data): void {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_CREATE, ['pattern' => $data->e, 'fromOperations' => FALSE]);

	}

	public function afterUpdate(\ApiData $data, array $properties): void {

		// linesList et thirdPartiesList ne sont pas des colonnes de la trame : elles portent les
		// tables filles, que PatternLib::update() écarte lui aussi avant d'écrire l'élément. status a son
		// propre événement, ci-dessous.
		$propertiesChanged = \securing\LogLib::getChangedProperties(
			$data->e['eOld'],
			$data->e,
			array_diff($properties, ['linesList', 'thirdPartiesList', 'status'])
		);

		// Sans propriété modifiée, la phrase du registre se réduirait à « Modification de la trame X () ».
		// L'API n'a qu'une route de modification là où l'écran a un geste par intention, elle reçoit donc
		// des corps qui ne changent que le statut, ou qui ne changent rien.
		if($propertiesChanged !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_UPDATE, ['pattern' => $data->e, 'properties' => $propertiesChanged]);
		}

		// Activer ou désactiver dit lequel des deux, ce qu'une phrase de modification ne dirait pas :
		// `PatternUi::getPropertyLabel()` ne nomme pas `status`, et le registre l'afficherait vide.
		if($data->e['eOld']['status'] !== $data->e['status']) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_STATUS, $data->e);
		}

	}

	public function afterDelete(\ApiData $data): void {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PATTERN_DELETE, $data->e);

	}

	public function getList(\ApiData $data): PatternModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	/**
	 * Les trois propriétés de la part privée se modifient ensemble.
	 *
	 * Leurs contrôles se lisent les uns les autres par `isBuilt()` (`Pattern::properties()`,
	 * étapes `privateAccountNumber.missing` et `privateAccountLabel.inconsistency`) : posée seule,
	 * `privateShare` laisse chaque étape passer sans rien vérifier, et la trame garde une part privée
	 * sans le compte où la porter.
	 */
	public function getStandalonePropertiesUpdate(\ApiData $data): array {

		return [
			'group' => [
				['privateShare', 'privateAccountNumber', 'privateAccountLabel'],
			]
		] + parent::getStandalonePropertiesUpdate($data);

	}

	public function getNewModel(\ApiData $data): PatternModel {
		return new PatternModel();
	}

	public function getNewElement(\ApiData $data): Pattern {
		return new Pattern();
	}

}
?>
