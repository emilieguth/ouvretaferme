<?php
namespace proof;

/**
 * Les justificatifs par l'API : leur lecture, comme la liste et la fiche de l'écran comptable
 * (`page/index.p.php`, `page/proof.p.php`), et leur dépôt, un fichier puis ses pages suivantes, comme
 * le dépôt de cet écran (`doCreate` et `doCreateFile`), par les mêmes Libs et la même chaîne du fichier
 * (`File::properties()` : type, taille, conversion, doublon).
 *
 * Le fichier voyage en base64 dans un corps JSON, l'API ne lisant que du JSON (`Api::load()`), comme la
 * vignette d'un produit (`base/media/lib/Api.l.php`).
 *
 * La ressource vit dans la base de la structure de la clé, que l'appel a connectée : son modèle ne porte
 * donc pas de borne de structure.
 *
 * Un dépôt par clé est signé du compte d'API, sous lequel tourne `requestPost()` : il ne paraît dans aucun
 * « Mes justificatifs », et la question « Qui a payé » ne se pose pas.
 *
 * Les justificatifs sont un usage de la comptabilité : la lecture demande `accounting.proof:read` ou
 * `accounting:read`, le dépôt `accounting.proof:write` ou `accounting:write`. Une clé lit et dépose ainsi
 * sans accès au reste de la comptabilité, et l'usage s'ouvre là où les justificatifs le sont, hors bêta de
 * l'écriture (`Structure::acceptApiScope()`). Leur ancien nom, `proof:*`, ouvre encore les mêmes routes
 * (`ApiSetting::SCOPE_NAMES_RENAMED`).
 *
 * Rien ne s'y modifie ni ne s'y supprime : la ressource n'a ni PUT, ni PATCH, ni DELETE.
 */
class Proof_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'proof';

	public function __construct() {

		$this->list(
			'proofList',
			[
				'?status' => Proof::getValidator('status'),
				'?folder' => Proof::getValidator('folder'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		$this->read('proof/{id}');

		/**
		 * Une page telle qu'elle a été déposée, comme l'écran la télécharge (`FilePage`, `downloadFile`) :
		 * le fichier passe par l'API plutôt que par l'adresse du stockage, qui le servirait sans jeton à qui
		 * connaît son hash. La première page par défaut, celle qu'un PDF porte seule.
		 */
		$this->requestGet('proof/{id}/download', [
			'?page' => new \FilterValidator(['int8', 'min' => 1, 'max' => ProofSetting::MAX_FILES])
		], function(\ApiData $data) {

			$eFile = $data->e['cFile']->find(fn(File $eFilePage) => $eFilePage['position'] === $data->get('?page', 1))->first();

			if($eFile === NULL) {
				throw new \ApiException('Not found', 'not_found', 404, []);
			}

			$content = FileLib::getContent($eFile);

			if($content === NULL) {
				throw new \ApiException('This file has not been kept', 'no_content', 412);
			}

			$eFile['proof'] = $data->e;

			$data->pushFile($content, new ProofUi()->getFileName($eFile), $eFile->getMimeType());

		});

		/**
		 * Un fichier déjà déposé n'est pas refusé : la réponse rend en 200 le justificatif qui le porte,
		 * pour qu'un client qui renvoie un dépôt interrompu le retrouve, dans la forme que `pushDeposit()`
		 * lui accorde. Un fichier dont seul le justificatif subsiste lui est rendu, comme à l'écran, et la
		 * réponse est la même.
		 *
		 * Les deux écrans du dépôt, comptable et « Mes justificatifs », demandent le droit de déposer
		 * (`Proof::canCreate()`, ouvert à toute l'équipe), et non `canWrite()`, que `requestPost()` juge par défaut et
		 * qui réserve à qui tient la comptabilité.
		 */
		$this->requestPost('proof', [], function(\ApiData $data) {

			$this->validateCreateReadOnly($data);

			if($data->e->acceptCreate() === FALSE) {
				throw new \ApiException('Can not create', 'accept_create', 412);
			}

			$this->checkTos($data);

			$content = $this->getContent($data);

			if(is_string($data->body['fileName'] ?? NULL) === FALSE) {
				throw new \ApiException('Missing fileName', 'missing_file_name', 400);
			}

			$fw = new \FailWatch();

			$this->catchFail($fw, fn() => ProofLib::createDeposit($data->e, $content, $data->body, 'api'));

			// Deux littéraux plutôt qu'un code calculé : la référence lit les codes de réponse dans le source
			if($data->e['found'] or $data->e['givenBack']) {
				$data->httpCode = 200;
			} else {
				$data->httpCode = 201;
			}
			$data->set('id', $data->e['id']);

			$this->pushDeposit($data);

		}, validate: ['canCreate']);

		/**
		 * Une page de plus, photo seulement, jusqu'à quinze : un PDF porte déjà toutes les siennes.
		 *
		 * La page ne s'ajoute qu'à un justificatif déposé par l'API, et ne modifie jamais ceux des membres :
		 * un justificatif déposé à l'écran ou par e-mail répond comme un identifiant absent (`getById()`).
		 *
		 * Ce justificatif est signé du compte d'API, qui n'est celui d'aucun membre : seul l'écran comptable ouvre
		 * l'ajout, à qui voit la comptabilité, droit que l'écran juge sur la page neuve (`File::canCreate()`,
		 * proof.p.php, doCreateFile) et non `Proof::canWrite()`, qui réserve à qui tient la comptabilité.
		 */
		$this->requestPost('proof/{id}/file', [], function(\ApiData $data) {

			ProofLib::fillLinks(new \Collection([$data->e]));

			$eFile = new File([
				'proof' => $data->e,
			]);

			if($eFile->acceptCreate() === FALSE) {
				throw new \ApiException('Can not add a page', 'accept_create', 412);
			}

			$this->checkTos($data);

			$content = $this->getContent($data);

			$fw = new \FailWatch();

			$eFile->build(['content'], ['content' => $content], new \PropertyList('create', 'page'));

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$this->catchFail($fw, fn() => FileLib::create($eFile));

			$data->httpCode = 201;

			$this->pushDeposit($data);

		}, validate: [fn(Proof $eProof) => new File(['proof' => $eProof])->canCreate()]);

		/**
		 * Ce que l'écran montre d'un justificatif à qui gère la structure : son fichier, son dossier et ce
		 * que la lecture en a relevé. Ni qui l'a déposé ou payé, ni l'e-mail qui l'a apporté, ni ses
		 * rattachements à la comptabilité. La date de dépôt est la seule d'un justificatif non lu. Les
		 * pages ne sortent que sur les routes qui désignent un justificatif par son id.
		 */
		$this->element(
			'proof\Proof',
			fn(\ApiData $data) => [
				'id',
				'fileName', 'name', 'type', 'files', 'size', 'folder', 'status',
				'reading', 'nature', 'direction', 'thirdPartyName', 'number', 'date', 'dueDate', 'amount', 'amountDueForPayment', 'vatByRate', 'vatAutoLiquidation', 'currency', 'paymentMethod',
				'createdAt',
				...($data->routeInfo['id'] ? ['pages'] : [])
			],
			[
				// Ce qu'une pièce corrigée en retrait ou en remise d'espèces, ou en avis de versement, a lu avant (tiers,
				// sens, TVA, reste à régler, échéance, règlement, selon la nature) reste en base pour revenir si la nature change encore,
				// mais ne sort pas plus que sur l'écran (`Proof::getPropertiesOutsideNature()`). L'autoliquidation suit la TVA
				'thirdPartyName' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('thirdParty') ? $e['thirdPartyName'] : NULL,
				'direction' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('direction') ? $e['direction'] : NULL,
				'dueDate' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('dueDate') ? $e['dueDate'] : NULL,
				'vatByRate' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('vatByRate') ? $e['vatByRate'] : NULL,
				'vatAutoLiquidation' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('vatByRate') ? $e['vatAutoLiquidation'] : NULL,
				'amountDueForPayment' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('amountDueForPayment') ? $e['amountDueForPayment'] : NULL,
				'paymentMethod' => fn(\ApiData $data, Proof $e) => $e->hasNatureProperty('paymentMethod') ? $e['paymentMethod'] : NULL,
				// Les pages sortent à plat : proof\File n'est pas une ressource de l'API, et n'a donc pas
				// de déclaration element() à emprunter. Une page effacée garde sa ligne, sans fichier.
				'pages' => fn(\ApiData $data, Proof $e) => $e['cFile']
					->makeArray(fn(File $eFile) => [
						'position' => $eFile['position'],
						'type' => $eFile['type'],
						'size' => $eFile['size'],
						'available' => ($eFile['hash'] !== NULL),
					]),
			]
		);

	}

	/**
	 * Là où les justificatifs sont fermés (`acceptProof()`), la ressource l'est aussi, en lecture comme en
	 * écriture : aucun `accept*` du module ne le dit, puisque l'écran se ferme en amont, par sa page. Le refus vient avant
	 * le chargement de l'élément, pour qu'un 404 ne dise pas quel identifiant existe.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($data->eStructure->acceptProof() === FALSE) {
			throw new \ApiException('Proofs are disabled', 'accept_proof', 412);
		}

		parent::load($data, $routeInfo);

	}

	/**
	 * Déposer n'emporte pas le droit de lire : sans `accounting.proof:read`, une clé reçoit l'identifiant seul, quel
	 * que soit le justificatif, sans quoi renvoyer un fichier suffirait à lire la fiche qui le porte.
	 */
	private function pushDeposit(\ApiData $data): void {

		if($data->hasScope('accounting.proof:read')) {
			$data->pushObject(NULL, $this->getById($data));
		} else {
			$data->push('id', $data->e['id']);
		}

	}

	/**
	 * Un justificatif déposé par l'API part à la lecture sans écran : il engage le compte qui a créé la clé ou
	 * autorisé l'application, que l'appel ne connecte pas, et qui accepte les dernières CGU et CGV sur la page des
	 * clés. Le refus vaut quel que soit le dossier, un dépôt rangé pouvant être relu ensuite par `doRead`.
	 */
	private function checkTos(\ApiData $data): void {

		if(
			$data->eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) and
			\user\TosLib::isPendingForApi($data->eAccessToken['user'], $data->eStructure)
		) {
			throw new \ApiException('The user who created this key or authorized this application must accept the latest terms of use and terms of sale of Ouvretaferme before proofs can be read', 'tos_pending', 412);
		}

	}

	/**
	 * Le fichier décodé, ou NULL pour un base64 invalide, que `File::content.received` refuse ensuite
	 * comme un fichier qui n'est pas arrivé. Le mode strict fait échouer un caractère hors alphabet, que
	 * le mode par défaut ignorerait en rendant un fichier tronqué.
	 */
	private function getContent(\ApiData $data): ?string {

		$content = $data->body['content'] ?? NULL;

		if(is_string($content) === FALSE) {
			throw new \ApiException('Missing content', 'missing_content', 400);
		}

		\media\ApiLib::checkUploadOpen();

		$decoded = base64_decode($content, TRUE);

		return ($decoded === FALSE) ? NULL : $decoded;

	}

	/**
	 * Les Libs du dépôt concluent leur `FailWatch` par `validate()`, qui lève une action web : elle devient
	 * ici l'erreur de l'API. Un refus sans fail tracé (la quinzième page prise entre le contrôle et le
	 * verrou) devient le refus d'état de la route.
	 */
	private function catchFail(\FailWatch $fw, \Closure $write): void {

		try {
			$write();
		} catch(\FailAction) {

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			throw new \ApiException('Can not create', 'accept_create', 412);

		}

	}

	public function getList(\ApiData $data): ProofModel {

		return $this->getNewModel($data)
			// Comme les onglets de l'écran, la corbeille ne se lit qu'en la demandant
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereStatus(Proof::ACTIVE, if: $data->exists('status') === FALSE)
			->whereFolder(fn() => $data->get('folder'), if: $data->exists('folder'))
			// La date du document, comme les autres listes de l'API : ces deux filtres écartent un justificatif
			// sans date relevée, et ce qui arrive depuis un dépôt se suit par `afterId`
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	/**
	 * L'élément se charge avant la lecture du corps, et c'est ici que se refuse l'ajout d'une page au
	 * justificatif d'un membre : dans la route, un corps invalide répondrait avant le refus, et la
	 * différence entre ses 400 et le 404 d'un identifiant absent dirait quels identifiants existent.
	 */
	public function getById(\ApiData $data): Proof {

		$eProof = parent::getById($data);

		if(
			$data->routeInfo['id'] and
			$data->routeInfo['requestMethod'] === 'POST' and
			$eProof->isDepositedByApi() === FALSE
		) {
			throw new \ApiException('Not found', 'not_found', 404, []);
		}

		return $eProof;

	}

	public function getNewModel(\ApiData $data): ProofModel {
		return new ProofModel();
	}

	public function getSelection(\ModuleModel $m): array {

		return Proof::getSelection() + [
			'cFile' => new FileModel()
				->select(File::getSelection())
				->sort(['position' => SORT_ASC])
				->delegateCollection('proof')
		];

	}

	public function getNewElement(\ApiData $data): Proof {
		return new Proof([
			'eStructure' => $data->eStructure,
		]);
	}

}
?>
