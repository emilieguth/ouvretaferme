<?php
namespace asset;

/**
 * L'écriture des fiches d'immobilisation relevées dans le tableau d'un cabinet : leur création, et le
 * retrait d'une reprise précédente. À côté de CabinetLib, qui lit, construit et compare sans jamais
 * écrire, et sur lequel le contrôle « Immobilisations » d'une demande d'aide comptable s'appuie pour
 * cette raison.
 *
 * Appelé par le script asset/configure/import. Chaque étape rend ses lignes de compte rendu par
 * `$out`, comme les étapes de financialYear\RepriseLib.
 */
class CabinetImportLib {

	/**
	 * Connecte la base de la structure et lui accroche un exercice.
	 *
	 * Asset::build() lit Structure::getConnected()['eFinancialYear'] pour savoir si la structure
	 * est en livre des recettes (accountLabel.check). Hors requête HTTP cette propriété n'est
	 * peuplée par personne : sans elle, le premier build() casse sur isCashReceipts() appelé
	 * sur NULL. L'exercice retenu est le plus récent, sauf $financialYearId.
	 */
	public static function connect(int $structureId, ?int $financialYearId, \Closure $out): \structure\Structure {

		$eStructure = \structure\StructureLib::getById($structureId);

		if($eStructure->empty()) {
			throw new \Exception('Structure '.$structureId.' introuvable. Elle doit exister avant l\'import.');
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$mFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::getSelection());

		if($financialYearId !== NULL) {
			$mFinancialYear->whereId($financialYearId);
		}

		$eFinancialYear = $mFinancialYear->sort(['startDate' => SORT_DESC])->get();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice comptable sur la structure '.$structureId);
		}

		$eStructure['eFinancialYear'] = $eFinancialYear;
		\structure\Structure::setConnected($eStructure);

		$out('Exercice de référence : #'.$eFinancialYear['id'].' '.$eFinancialYear['startDate'].' au '.$eFinancialYear['endDate']);

		return $eStructure;

	}

	/**
	 * L'auteur des fiches. createdBy vaut par défaut ConnectionLib::getOnline() (Asset.m.php), qui ne
	 * rend personne hors session : la colonne n'est pas nullable et l'insert échoue. L'auteur de
	 * l'import se désigne donc explicitement, il n'y a pas de valeur raisonnable à deviner.
	 */
	public static function getUser(\structure\Structure $eStructure, ?int $userId, bool $write, \Closure $out): \user\User {

		if($userId === NULL) {

			if($write) {
				throw new \Exception('Paramètre user=<id> requis pour écrire');
			}

			return new \user\User();

		}

		$eUser = \user\User::model()->select(['id', 'firstName', 'lastName'])->whereId($userId)->get();

		if($eUser->empty()) {
			throw new \Exception('Utilisateur '.$userId.' introuvable.');
		}

		if(\structure\MemberLib::isMember($eUser, $eStructure) === FALSE) {
			throw new \Exception('L\'utilisateur '.$userId.' n\'est pas membre de la structure '.$eStructure['id'].'.');
		}

		$out('Fiches créées au nom de #'.$eUser['id'].' '.$eUser['firstName'].' '.$eUser['lastName']);

		return $eUser;

	}

	/**
	 * Crée une fiche par ligne du tableau relevé, chacune construite par CabinetLib::buildAsset(),
	 * donc par build(). Sans $write, les lignes ne sont que construites.
	 *
	 * @return array{created: int, refused: int, divergent: int, unresolved: int}
	 */
	public static function import(\structure\Structure $eStructure, array $assets, \user\User $eUser, bool $write, \Closure $out): array {

		$cAccountPlan = \account\AccountLib::deferred($eStructure, $eStructure['eFinancialYear']);

		$counts = [
			'created' => 0,
			'refused' => 0,
			'divergent' => 0,
			'unresolved' => 0,
		];

		foreach($assets as $index => $asset) {

			$label = str_pad((string)($index + 1), 3, ' ', STR_PAD_LEFT).'. '.mb_substr((string)($asset['description'] ?? ''), 0, 32);

			[$eAsset, $fails] = CabinetLib::buildAsset($asset, $cAccountPlan);

			if($eAsset === NULL) {

				$counts['refused']++;

				if(str_starts_with($fails[0], 'compte ')) {
					$counts['unresolved']++;
					$out($label.'  refusé : '.$fails[0]);
				} else {
					$out($label);
					foreach($fails as $fail) {
						$out('        refusé : '.$fail);
					}
				}

				continue;

			}

			if($write) {

				try {

					$eAsset['createdBy'] = $eUser;
					AssetLib::create($eAsset);
					$counts['created']++;

					// resume() retrouve aussi le dérogatoire, sur le plan fiscal théorique de OTF, que
					// le cabinet ne suit pas toujours : une structure portait 594,84 € de dérogatoire recalculé
					// contre 162,18 € au 145. Le solde du tableau se pose donc ensuite comme à l'écran,
					// par le champ de reprise, qui remet la reprise déjà constatée à zéro.
					$excessGap = NULL;

					if(isset($asset['excessEnd']) and $eAsset['isExcess']) {

						// resume() écrit par Asset::model()->update($eAsset, …), qui laisse l'élément
						// tel quel : le dérogatoire recalculé ne se lit qu'en base.
						$eAssetResumed = Asset::model()
							->select(['excessAmortization', 'excessRecovery'])
							->whereId($eAsset['id'])
							->get();

						$excessComputed = round($eAssetResumed['excessAmortization'] - $eAssetResumed['excessRecovery'], 2);

						$fw = new \FailWatch();

						$eAsset->build(['excessAmortization'], ['excessAmortization' => $asset['excessEnd']]);

						$fw->validate();

						AssetLib::update($eAsset, ['excessAmortization']);

						$excessGap = round((float)$eAsset['excessAmortization'] - $excessComputed, 2);

					}

					// Sur une fiche reprise, AmortizationLib::resume() REJOUE le plan et écrase
					// economicAmortization par son propre calcul : la valeur du tableau n'est pas
					// posée, elle est retrouvée. Rien ne garantit qu'elle le soit (le cabinet peut
					// proratiser autrement), donc l'écart se mesure au lieu d'être supposé.
					$expected = round((float)($asset['economicEnd'] ?? 0), 2);
					$computed = round((float)$eAsset['economicAmortization'], 2);
					$gap = round($computed - $expected, 2);

					if(abs($gap) >= 0.01) {
						$counts['divergent']++;
						$out($label.'  créée #'.$eAsset['id'].'  cumul recalculé '.self::money($computed).' contre '.self::money($expected).' au tableau, écart '.self::money($gap));
					} else {
						$out($label.'  créée #'.$eAsset['id']);
					}

					if($excessGap !== NULL) {
						$out('        dérogatoire repris '.self::money($eAsset['excessAmortization']).', OTF recalculait '.self::money($excessComputed).($excessGap !== 0.0 ? ', écart '.self::money($excessGap) : ''));
					}

				} catch(\Exception $e) {
					$counts['refused']++;
					$out($label.'  ÉCHEC : '.$e->getMessage());
				}

			} else {
				$counts['created']++;
				$out(sprintf('%-40s %12s  %s / %d mois', $label, self::money($eAsset['value']), $eAsset['economicMode'] ?? '?', $eAsset['economicDuration'] ?? 0));
			}

		}

		return $counts;

	}

	/**
	 * Retire les fiches d'une reprise précédente, toutes ou aucune : chaque fiche doit porter la date
	 * de reprise désignée, leur nombre tomber sur $expected quand il est donné, et chacune accepter
	 * sa suppression. $resumeDate vaut une date, `none` pour des fiches saisies à la main sans date
	 * de reprise, ou `all` pour un registre que la structure a constitué elle-même en mêlant les
	 * deux, par l'import d'un tableur et par l'écran (une structure, 08/10/2026).
	 *
	 * @return int le nombre de fiches supprimées, ou à supprimer sans $write
	 */
	public static function purge(string $resumeDate, ?int $expected, bool $write, \Closure $out, string $intro): int {

		$cAsset = Asset::model()
			->select(Asset::getSelection())
			->getCollection();

		$cAssetResumed = match($resumeDate) {
			'all' => $cAsset,
			'none' => $cAsset->find(fn($e) => $e['resumeDate'] === NULL),
			default => $cAsset->find(fn($e) => $e['resumeDate'] === $resumeDate),
		};

		$designation = match($resumeDate) {
			'all' => 'saisie(s) par la structure',
			'none' => 'saisie(s) sans date de reprise',
			default => 'reprise(s) au '.$resumeDate,
		};

		$out($intro.' · '.$cAsset->count().' fiche(s), dont '.$cAssetResumed->count().' '.$designation.($write ? '' : ' · DRY-RUN, rien ne sera écrit'));
		$out(str_repeat('=', 78));

		if($cAssetResumed->count() !== $cAsset->count()) {
			throw new \Exception(($cAsset->count() - $cAssetResumed->count()).' fiche(s) ne sont pas '.$designation.' : elles ne viennent pas de cette reprise, rien n\'est supprimé.');
		}

		if($expected !== NULL and $cAssetResumed->count() !== $expected) {
			throw new \Exception($cAssetResumed->count().' fiche(s) trouvée(s) pour '.$expected.' attendue(s) : le registre a changé depuis la préparation, rien n\'est supprimé.');
		}

		// Une immobilisation en cours soldée par une fiche est close et refuse sa suppression tant que
		// cette fiche existe, AssetLib::delete() ne la rouvrant qu'en supprimant la fiche. Elle s'accepte
		// donc quand la fiche qui la solde part avec elle, et se supprime après elle.
		$assetsInProgress = [];

		foreach($cAssetResumed as $eAsset) {
			if($eAsset['assetInProgress']->notEmpty()) {
				$assetsInProgress[] = $eAsset['assetInProgress']['id'];
			}
		}

		// La purge défait l'import qui a créé la fiche, sortie comprise : d'où acceptPurge() et non acceptDelete()
		$cAssetRefused = $cAssetResumed->find(fn($e) => $e->acceptPurge() === FALSE and in_array($e['id'], $assetsInProgress) === FALSE);

		if($cAssetRefused->notEmpty()) {

			foreach($cAssetRefused as $eAsset) {
				$out('  refusé : #'.$eAsset['id'].' '.$eAsset['description'].' n\'accepte pas sa suppression');
			}

			throw new \Exception($cAssetRefused->count().' fiche(s) refusent leur suppression : rien n\'est supprimé.');

		}

		$cAssetOrdered = $cAssetResumed->find(fn($e) => in_array($e['id'], $assetsInProgress) === FALSE);
		$cAssetOrdered->appendCollection($cAssetResumed->find(fn($e) => in_array($e['id'], $assetsInProgress)));

		foreach($cAssetOrdered as $eAsset) {

			$out(sprintf('  #%-4d %-36s %12s  cumul %10s', $eAsset['id'], mb_substr($eAsset['description'], 0, 36), self::money($eAsset['value']), self::money($eAsset['economicAmortization'])));

			if($write) {

				AssetLib::delete($eAsset);

				\securing\LogLib::createByValues(\securing\LogSetting::ASSET_DELETE, ['asset' => $eAsset]);

			}

		}

		return $cAssetResumed->count();

	}

	private static function money(?float $value): string {
		return number_format((float)$value, 2, ',', ' ');
	}

}
?>
