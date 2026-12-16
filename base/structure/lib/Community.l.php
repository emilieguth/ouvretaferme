<?php
namespace structure;

class CommunityLib extends CommunityCrud {

	public static function createForStructure(\structure\Structure $eStructure): void {

		if($eStructure->isCommunity() === FALSE) {
			return;
		}

		$e = new Community([
			'structure' => $eStructure,
		]);

		$e['fqn'] = self::getFreeFqn($eStructure);

		parent::create($e);

	}

	public static function update(Community $e, array $properties): void {

		Community::model()->beginTransaction();

		try {

			if(in_array('fqn', $properties)) {

				$e->expects(['structure', 'oldFqn']);

				if($e['fqn'] !== $e['oldFqn']) {

					$cCommunityRedirect = CommunityRedirect::model()
						->select(['id'])
						->whereFqn($e['fqn'])
						->whereStructure($e['structure'])
						->getCollection();

					foreach($cCommunityRedirect as $eCommunityRedirect) {
						CommunityRedirectLib::delete($eCommunityRedirect);
					}

					CommunityRedirectLib::create(new CommunityRedirect([
						'fqn' => $e['oldFqn'],
						'structure' => $e['structure'],
					]));

				}

			}

			parent::update($e, $properties);

			Community::model()->commit();

		} catch(\DuplicateException) {

			Community::model()->rollBack();

			Community::fail('fqn.duplicate');

		}

	}

	public static function getPropertiesAdministrative(\structure\Structure $eStructure): array {

		$properties = [];

		if($eStructure->acceptGroupQuotationSetting()) {
			$properties[] = 'fqn';
		}

		// Le périmètre dit où le réseau intervient, et l'outil des aides le lit.
		if($eStructure->acceptCommunityDepartments()) {
			$properties[] = 'departments';
		}

		return $properties;

	}

	public static function getFreeFqn(\structure\Structure $eStructure): string {

		$eStructure->expects(['id', 'name']);

		// toFqn() translittère après avoir abaissé la casse, et « ® » y devient « R ».
		$base = rtrim(substr(strtolower(toFqn($eStructure['name'])), 0, \Filter::MAX_FQN_SIZE), '-');

		if(
			$base !== '' and
			in_array($base, RESERVED_FQN) === FALSE and
			self::isFqnTaken($base, $eStructure) === FALSE
		) {
			return $base;
		}

		$position = 1;

		do {

			$suffix = '-'.$eStructure['id'].($position > 1 ? '-'.$position : '');

			if($base === '') {
				$fqn = 'groupe'.$suffix;
			} else {
				$fqn = rtrim(substr($base, 0, \Filter::MAX_FQN_SIZE - strlen($suffix)), '-').$suffix;
			}

			$position++;

		} while(self::isFqnTaken($fqn, $eStructure));

		return $fqn;

	}

	/**
	 * Une adresse est prise quand un autre groupe la porte, ou l'a portée : une redirection ne se reprend pas.
	 */
	public static function isFqnTaken(string $fqn, \structure\Structure $eStructure): bool {

		return (
			Community::model()
				->whereFqn($fqn)
				->whereStructure('!=', $eStructure)
				->exists() or
			CommunityRedirect::model()
				->whereFqn($fqn)
				->whereStructure('!=', $eStructure)
				->exists()
		);

	}

	/**
	 * Le groupe dont l'adresse actuelle ou ancienne vaut `$fqn`. L'appelant compare l'adresse du groupe à ce
	 * qu'il a lu pour savoir s'il doit rediriger.
	 */
	public static function getByAddress(string $fqn): Community {

		// Refusée avant la requête : une chaîne qui n'est pas une adresse ne peut pas être en base, et une
		// chaîne non ASCII comparée à la colonne ascii_bin lève.
		if(isFqn($fqn) === FALSE) {
			return new Community();
		}

		$eCommunity = Community::model()
			->select(Community::getSelection())
			->whereFqn($fqn)
			->get();

		if($eCommunity->notEmpty()) {
			return $eCommunity;
		}

		$eCommunityRedirect = CommunityRedirect::model()
			->select(['structure'])
			->whereFqn($fqn)
			->get();

		if($eCommunityRedirect->empty()) {
			return new Community();
		}

		return self::getByStructure($eCommunityRedirect['structure']);

	}

	/**
	 * Pose le `Community` de chaque groupe d'une collection, en une requête.
	 *
	 * `Structure::community()` interroge la base groupe par groupe et ne consulte son cache
	 * qu'après avoir constaté l'absence de la propriété : la poser ici la rend gratuite pour
	 * tous les appelants suivants.
	 */
	public static function prepareByStructures(\Collection $cStructure): \Collection {

		if($cStructure->empty()) {
			return $cStructure;
		}

		$cCommunity = Community::model()
			->select(Community::getSelection())
			->whereStructure('IN', $cStructure)
			->getCollection(index: 'structure');

		foreach($cStructure as $eStructure) {
			$eStructure['community'] = $cCommunity[$eStructure['id']] ?? new Community();
		}

		return $cStructure;

	}

	/**
	 * Le compteur de sous-groupes, tenu à la création et à la suppression.
	 *
	 * ⚠️ `sections + 1` en SQL et jamais une relecture suivie d'une écriture : l'opération est
	 * atomique sur une ligne qu'on ne détient pas, et deux créations simultanées perdraient sinon
	 * l'une des deux. Même forme que `product\ProductLib` pour son compteur de variantes.
	 */
	public static function incrementSections(\structure\Structure $eStructure, int $increment): void {

		Community::model()
			->whereStructure($eStructure)
			->update(['sections' => new \Sql('sections + '.$increment)]);

	}

	/**
	 * Le taux des places d'un réseau suit ses produits sur la grille de la nouvelle zone, comme la
	 * livraison (`selling\ConfigurationLib::realignVatZone()`). Un taux devenu inconnu ou nul
	 * rend la place exonérée : la vente ne s'écrit pas sans taux, et le 0 % ne se choisit pas.
	 */
	public static function realignLearningVat(Structure $eStructure, string $vatZoneFrom, ?string $vatZoneTo): void {

		$eCommunity = self::getByStructure($eStructure);

		if(
			$eCommunity->empty() or
			$eCommunity['learningVat'] === NULL
		) {
			return;
		}

		$vat = \product\ProductSetting::getVatRealignment($vatZoneFrom, $vatZoneTo)[$eCommunity['learningVat']] ?? $eCommunity['learningVat'];

		// La règle de `Community::isLearningVat()`, lue sur la zone d'arrivée et non sur la structure :
		// l'élément que reçoit `StructureLib::update()` ne porte que les colonnes qu'il écrit.
		$vatRates = \product\ProductSetting::getVatRatesByZone($vatZoneTo);

		$eCommunity['learningVat'] = (array_key_exists($vat, $vatRates) and $vatRates[$vat] > 0) ? $vat : NULL;

		self::update($eCommunity, ['learningVat']);

	}

	/**
	 * Le taux de TVA des places d'un réseau (`Community.learningVat`), exonérées sinon, comme toute
	 * formation professionnelle continue (CGI, art. 261, 4, 4°, a). La vente d'une place le porte
	 * (`payment\DateEnrollmentSaleLib`), et la page publique l'affiche avant le paiement.
	 *
	 * Lu sur la ligne du réseau et non sur son mémo : dans la transaction qui écrit la vente, un
	 * réglage changé dans le même processus vaut pour la place suivante.
	 */
	public static function getLearningVatRate(Structure $eStructure): float {

		// `ProductSetting::getVatRate()` ne rend 0 que pour une structure qui a répondu non : celle
		// qui n'a jamais répondu porte NULL, et sa vente reste pourtant hors TVA (`SaleLib::fillVat()`).
		if($eStructure->hasVat() === FALSE) {
			return 0.0;
		}

		$vat = self::getByStructure($eStructure)['learningVat'];

		if($vat === NULL) {
			return 0.0;
		}

		// Un changement de pays que `ProductSetting::isVatZoneChange()` ne réaligne pas (vers la
		// Belgique) laisse une clé que la nouvelle grille ignore. La place part exonérée plutôt que de
		// faire échouer le paiement d'une personne qui n'y peut rien, et l'équipe en est avertie.
		if(Community::isLearningVat($eStructure, $vat) === FALSE) {
			trigger_error('Learning VAT key '.$vat.' unknown for structure #'.$eStructure['id'].', sale exempted', E_USER_WARNING);
			return 0.0;
		}

		return \product\ProductSetting::getVatRate(Community::getLearningStructure($eStructure), $vat);

	}

	public static function getByStructure(\structure\Structure $eStructure): Community {

		return Community::model()
			->select(Community::getSelection())
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * Les codes des départements dont un mot du nom ou le code commence par la saisie, dans l'ordre de
	 * `SchoolLib::DEPARTMENTS`, tous quand elle est vide : « rhin » trouve les deux Rhin, « alpes » les trois
	 * départements alpins. `toFqn()` sépare les mots par un tiret, qui sert donc de bord de mot.
	 * Le nom entier passe devant, pour que « loire » propose la Loire avant l'Indre-et-Loire, et
	 * `$exclude` écarte ce qui est déjà choisi.
	 */
	public static function getDepartments(string $query, array $exclude = []): array {

		$needle = toFqn($query);
		$code = mb_strtoupper(trim($query));

		$departmentsExact = [];
		$departments = [];

		foreach(SchoolLib::DEPARTMENTS as $department => [$name]) {

			$department = (string)$department;

			if(in_array($department, $exclude, TRUE)) {
				continue;
			}

			if($needle !== '' and toFqn($name) === $needle) {
				$departmentsExact[] = $department;
			} else if($needle === '' or str_contains('-'.toFqn($name), '-'.$needle) or str_starts_with($department, $code)) {
				$departments[] = $department;
			}

		}

		return [...$departmentsExact, ...$departments];

	}

}
