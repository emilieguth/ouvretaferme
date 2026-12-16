<?php
namespace cash;

/**
 * La case « TVA autoliquidée » d'un achat saisi à la main au cahier (`vatAutoLiquidation`), telle que le panneau
 * la poste : le montant saisi est le montant payé, hors taxes, et le taux donne la TVA due et déductible.
 *
 * Un bien acheté dans un autre pays de l'Union et ramené en France est une acquisition intracommunautaire, dont
 * l'acheteur doit la TVA (article 256 bis du CGI, I, 3°, et article 283 du CGI, 2 bis). Seule une structure
 * redevable de la TVA à la date de l'achat la déclare : une structure en franchise ne la déduit pas
 * (article 293 E du CGI, I), et le build lui refuse la case même postée. Un achat non coché garde la règle de
 * toujours, HT et TVA faisant le TTC.
 *
 * Les quatre régimes se parcourent (`eachRegime()`) : l'assujettissement décide seul, au livre des recettes
 * comme en comptabilité.
 *
 * La signature de la ligne porte la case, cochée seulement (`testSignature()`), et l'API la lit sans l'écrire
 * (`testApiDoesNotWriteTheCase()`) ; une ligne cochée que l'API modifie garde sa case, rejugée (`testApiRejudgesTheCase()`).
 *
 * Lancement : dev/test package=cash file=CashAutoLiquidation
 */
class CashAutoLiquidationTest extends RegisterFixtureTest {

	private const ACCOUNT_PURCHASE = '607';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	private function getRegister(): Register {
		return $this->once('register', fn() => $this->createRegisterOpen(hasAccounts: TRUE));
	}

	public function testAutoLiquidationFollowsRegime(): void {

		// Le rollback annule l'écriture en base, pas la configuration que la structure connectée garde en mémoire
		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {
			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setHasVat($hasVat);

				$this->assertEquals($hasVat, \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), \Clock::date()), $label.' : le décor pose l\'assujettissement à la date de la ligne');

				// Un achat non coché : HT et TVA font le TTC, ou tout le montant sans TVA
				[$eCashUsual, $fwUsual] = $this->buildCash(Cash::BUY_MANUAL, $hasVat
					? ['amountIncludingVat' => 120.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0]
					: ['amountIncludingVat' => 120.00]
				);

				$this->assertTrue($fwUsual->ok(), $label.' : l\'achat non coché est accepté, lu : '.json_encode($fwUsual->get()));
				$this->assertFalse($eCashUsual['vatAutoLiquidation'], $label.' : l\'achat non coché n\'est pas autoliquidé');
				$this->assertEquals($hasVat, $eCashUsual['vatAutoLiquidationAccepted'], $label.' : le panneau propose la case à la seule structure redevable');

				// Le même achat coché : 100 € payés sans TVA, 20 % de TVA autoliquidée
				[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0, 'vatAutoLiquidation' => '1']);

				if($hasVat) {

					$this->assertTrue($fw->ok(), $label.' : la structure redevable autoliquide son achat, lu : '.json_encode($fw->get()));
					$this->assertTrue($eCash['vatAutoLiquidation'], $label.' : la ligne est autoliquidée');
					$this->assertEquals([100.00, 100.00, 20.00, 20.0], [$eCash['amountIncludingVat'], $eCash['amountExcludingVat'], $eCash['vat'], $eCash['vatRate']], $label.' : le montant payé, le HT qui l\'égale, la TVA due et son taux');

					CashLib::create($eCash);

					$eCashRead = Cash::model()
						->select(['vatAutoLiquidation', 'amountIncludingVat', 'vat'])
						->whereId($eCash['id'])
						->get();

					$this->assertEquals([TRUE, 100.00, 20.00], [$eCashRead['vatAutoLiquidation'], (float)$eCashRead['amountIncludingVat'], (float)$eCashRead['vat']], $label.' : la ligne écrite garde la case et ses montants');

				} else {

					$this->assertTrue($fw->has('Cash::vatAutoLiquidation.accept'), $label.' : une structure en franchise ne peut pas autoliquider, même en postant la case, lu : '.json_encode($fw->get()));

				}

			});
		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/** Les montants d'une ligne autoliquidée se contrôlent autrement, et ceux d'une ligne non cochée comme avant. */
	public function testAutoLiquidationAmounts(): void {

		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {

			$this->setHasVat(TRUE);

			[, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 120.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0, 'vatAutoLiquidation' => '1']);
			$this->assertTrue($fw->has('Cash::amountConsistencyAutoLiquidation'), 'autoliquidée, le HT doit égaler le montant payé, lu : '.json_encode($fw->get()));

			[, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => 0.00, 'vatRate' => 0.0, 'vatAutoLiquidation' => '1']);
			$this->assertTrue($fw->has('Cash::vatRate.autoLiquidation'), 'autoliquidée, la ligne demande le taux du bien, lu : '.json_encode($fw->get()));

			// La TVA due est le HT au taux du bien, au centime d'arrondi près : nulle, l'import n'écrirait aucune ligne de TVA
			foreach([[0.00, FALSE], [5.00, FALSE], [999.00, FALSE], [20.01, TRUE], [19.99, TRUE]] as [$vat, $accepted]) {

				[, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => $vat, 'vatRate' => 20.0, 'vatAutoLiquidation' => '1']);

				$this->assertEquals($accepted, $fw->has('Cash::vatConsistencyAutoLiquidation') === FALSE, 'autoliquidée, une TVA de '.$vat.' pour 100 à 20 % est '.($accepted ? 'acceptée' : 'refusée').', lu : '.json_encode($fw->get()));

			}

			[, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0]);
			$this->assertTrue($fw->has('Cash::amountConsistency'), 'non cochée, HT et TVA font toujours le TTC, lu : '.json_encode($fw->get()));

		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/** Seul l'achat saisi à la main porte la case : une autre source ne la construit pas. */
	public function testOnlyManualPurchase(): void {

		foreach([Cash::BUY_MANUAL => TRUE, Cash::SELL_MANUAL => FALSE, Cash::OTHER => FALSE, Cash::BANK_MANUAL => FALSE] as $source => $expected) {

			$eCash = new Cash([
				'register' => $this->getRegister(),
				'source' => $source,
				'type' => ($source === Cash::SELL_MANUAL) ? Cash::CREDIT : Cash::DEBIT,
				'date' => \Clock::date(),
			]);

			$this->assertEquals($expected, in_array('vatAutoLiquidation', CashLib::getPropertiesCreate()($eCash), TRUE), $source.' : la case '.($expected ? 'se construit' : 'ne se construit pas'));

		}

	}

	/**
	 * La case change l'écriture que tire la ligne, donc la signature la couvre. Elle n'entre dans la donnée signée
	 * que cochée : une ligne décochée signe exactement les quinze valeurs d'avant la case, ce qui garde intactes les
	 * signatures déjà posées (CGI, art. 286, I, 3° bis).
	 */
	public function testSignature(): void {

		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {

			$this->setHasVat(TRUE);

			$keysBefore = ['position', 'register', 'balance', 'amountIncludingVat', 'amountExcludingVat', 'vat', 'vatRate', 'type', 'date', 'description', 'status', 'source', 'cashflow', 'sale', 'invoice'];

			foreach([FALSE, TRUE] as $checked) {

				$label = $checked ? 'cochée' : 'décochée';

				[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, $checked
					? ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0, 'vatAutoLiquidation' => '1']
					: ['amountIncludingVat' => 120.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0]
				);

				$this->assertTrue($fw->ok(), $label.' : la ligne est acceptée, lu : '.json_encode($fw->get()));

				CashLib::create($eCash);

				$eCashStored = CashLib::getById($eCash['id']);
				$data = CashLib::getSignatureData($eCashStored);

				$this->assertEquals($checked ? array_merge($keysBefore, ['vatAutoLiquidation']) : $keysBefore, array_keys($data), $label.' : la donnée signée porte la case seulement cochée');
				$this->assertLastSignatureMatches($eCash);
				$this->assertEquals(\securing\Signature::INTACT, \securing\SignatureControlLib::controlReference($this->eStructure, \securing\Signature::CASH, $eCash['id'], $data), $label.' : la ligne signée est intacte');

				// Écrit sans CashLib::update() ni build() : le cas éprouve une case changée en base sans nouvelle signature
				Cash::model()
					->whereId($eCash['id'])
					->update(['vatAutoLiquidation' => !$checked]);

				$this->assertEquals(\securing\Signature::ALTERED, \securing\SignatureControlLib::controlReference($this->eStructure, \securing\Signature::CASH, $eCash['id'], CashLib::getSignatureData(CashLib::getById($eCash['id']))), $label.' : basculer la case sans signer altère la ligne');

			}

		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/**
	 * L'API lit la case et ne l'écrit pas : la liste des propriétés que sa modification construit ne la porte pas.
	 * Elle garde les montants, que le build juge avec la case enregistrée (`testApiRejudgesTheCase()`).
	 */
	public function testApiDoesNotWriteTheCase(): void {

		$amounts = ['amountIncludingVat', 'amountExcludingVat', 'vatRate', 'vat'];

		foreach([FALSE, TRUE] as $checked) {

			$eCash = new Cash([
				'register' => $this->getRegister(),
				'status' => Cash::DRAFT,
				'source' => Cash::BUY_MANUAL,
				'type' => Cash::DEBIT,
				'date' => \Clock::date(),
				'vatAutoLiquidation' => $checked,
			]);

			$propertiesWeb = CashLib::getPropertiesUpdate()($eCash);
			$propertiesApi = CashLib::getPropertiesUpdate('api')($eCash);

			$label = $checked ? 'cochée' : 'décochée';

			$this->assertTrue(in_array('vatAutoLiquidation', $propertiesWeb, TRUE), $label.' : le panneau modifie la case');
			$this->assertFalse(in_array('vatAutoLiquidation', $propertiesApi, TRUE), $label.' : l\'API ne la modifie pas');
			$this->assertEquals($amounts, array_values(array_intersect($amounts, $propertiesApi)), $label.' : l\'API modifie les montants, jugés avec la case enregistrée');

		}

	}

	/**
	 * Une ligne cochée que l'API modifie sans poster la case la garde, et le build la rejuge : il refuse une date où la
	 * structure n'est plus redevable, un passage sans justificatif, et juge les montants comme ceux d'une ligne cochée.
	 */
	public function testApiRejudgesTheCase(): void {

		$hasVatBefore = \structure\Structure::getConnected()->conf()['hasVat'];

		try {

			$this->setHasVat(TRUE);

			$eCash = $this->createAutoLiquidated();
			$propertiesApi = CashLib::getPropertiesUpdate('api')($eCash);

			foreach(['date', 'accountNumber', 'amountIncludingVat', 'amountExcludingVat', 'vatRate', 'vat'] as $property) {
				$this->assertTrue(in_array($property, $propertiesApi, TRUE), 'l\'API modifie '.$property.' d\'une ligne cochée');
			}

			// Les montants se jugent avec la case enregistrée
			$fw = $this->buildApi($eCash, ['amountIncludingVat' => 50.00, 'amountExcludingVat' => 50.00, 'vatRate' => 20.0, 'vat' => 10.00]);
			$this->assertTrue($fw->ok(), 'l\'API corrige les montants d\'une ligne cochée, lu : '.json_encode($fw->get()));

			$fw = $this->buildApi($eCash, ['amountIncludingVat' => 60.00, 'amountExcludingVat' => 50.00, 'vatRate' => 20.0, 'vat' => 10.00]);
			$this->assertTrue($fw->has('Cash::amountConsistencyAutoLiquidation'), 'l\'API ne fait pas d\'une ligne cochée une TVA payée au vendeur, lu : '.json_encode($fw->get()));

			$fw = $this->buildApi($eCash, ['amountIncludingVat' => 50.00, 'amountExcludingVat' => 50.00, 'vatRate' => 20.0, 'vat' => 0.00]);
			$this->assertTrue($fw->has('Cash::vatConsistencyAutoLiquidation'), 'l\'API ne vide pas la TVA d\'une ligne cochée, lu : '.json_encode($fw->get()));

			// La date se rejuge : redevable, elle passe ; en franchise, elle est refusée
			$fw = $this->buildApi($eCash, ['date' => $eCash['date']]);
			$this->assertTrue($fw->ok(), 'redevable, l\'API garde la date d\'une ligne cochée, lu : '.json_encode($fw->get()));

			$this->setHasVat(FALSE);

			$fw = $this->buildApi($eCash, ['date' => $eCash['date']]);
			$this->assertTrue($fw->has('Cash::date.autoLiquidation'), 'à une date de franchise, la ligne cochée est refusée, lu : '.json_encode($fw->get()));

			$this->setHasVat(TRUE);

			// Le passage sans justificatif se rejuge aussi. La marque « justificatif manquant » se pose sans build() : le cas
			// éprouve le choix du traitement sur une ligne qui l'attend, pas la façon dont elle l'a reçu
			Cash::model()
				->whereId($eCash['id'])
				->update(['proofStatus' => Cash::MISSING]);

			$eCash = CashLib::getById($eCash['id']);

			$fw = $this->buildApi($eCash, ['accountNumber' => self::ACCOUNT_PURCHASE, 'isWithoutProof' => \proof\WithoutProofLib::CHARGE]);
			$this->assertTrue($fw->has('Cash::isWithoutProof.autoLiquidation'), 'une ligne cochée ne passe pas sans justificatif, lu : '.json_encode($fw->get()));

			$fw = $this->buildApi($eCash, ['accountNumber' => self::ACCOUNT_PURCHASE, 'isWithoutProof' => \proof\WithoutProofLib::NOT_CHARGE]);
			$this->assertFalse($fw->has('Cash::isWithoutProof.autoLiquidation'), 'le refus vise le seul passage sans justificatif, lu : '.json_encode($fw->get()));

			// Le compte se rejuge : une dépense qui attend son justificatif et passe hors des charges, au 108, ne déduit pas de TVA
			$fw = $this->buildApi($eCash, ['accountNumber' => (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS]);
			$this->assertTrue($fw->has('Cash::accountNumber.autoLiquidation'), 'une ligne cochée ne passe pas sur un compte hors charges, lu : '.json_encode($fw->get()));

			$fw = $this->buildApi($eCash, ['accountNumber' => self::ACCOUNT_PURCHASE]);
			$this->assertFalse($fw->has('Cash::accountNumber.autoLiquidation'), 'une ligne cochée garde son compte de charge, lu : '.json_encode($fw->get()));

		} finally {
			\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatBefore;
		}

	}

	/** Une ligne cochée enregistrée, relue comme la modification la charge. */
	private function createAutoLiquidated(): Cash {

		[$eCash, $fw] = $this->buildCash(Cash::BUY_MANUAL, ['amountIncludingVat' => 100.00, 'amountExcludingVat' => 100.00, 'vat' => 20.00, 'vatRate' => 20.0, 'vatAutoLiquidation' => '1']);

		$this->assertTrue($fw->ok(), 'la ligne cochée du décor est acceptée, lu : '.json_encode($fw->get()));

		CashLib::create($eCash);

		return CashLib::getById($eCash['id']);

	}

	/** Le build d'une modification par l'API qui nomme ses propriétés, sur une copie de la ligne. */
	private function buildApi(Cash $eCash, array $input): \FailWatch {

		$eCashUpdated = clone $eCash;

		$fw = new \FailWatch();
		$eCashUpdated->build(array_keys($input), $input);

		return $fw;

	}

	public function testRefusalsHaveAMessage(): void {

		foreach([
			'Cash::vatAutoLiquidation.accept', 'Cash::vatRate.autoLiquidation', 'Cash::amountConsistencyAutoLiquidation', 'Cash::vatConsistencyAutoLiquidation',
			'Cash::date.autoLiquidation', 'Cash::accountNumber.autoLiquidation', 'Cash::isWithoutProof.autoLiquidation',
		] as $fqn) {

			$message = AlertUi::getError($fqn);

			$this->assertTrue(is_string($message) and $message !== '', 'le fail '.$fqn.' a un message dans cash\AlertUi, lu : '.json_encode($message));

		}

	}

	/**
	 * Rejoue le POST du panneau de création, date déjà choisie.
	 *
	 * @return array{0: Cash, 1: \FailWatch}
	 */
	private function buildCash(string $source, array $amounts): array {

		$eCash = new Cash([
			'register' => $this->getRegister(),
			'source' => $source,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
		]);

		CashLib::fill($eCash);

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $amounts + [
			'type' => Cash::DEBIT,
			'accountNumber' => self::ACCOUNT_PURCHASE,
			'description' => 'Achat du décor',
		]);

		return [$eCash, $fw];

	}

	/** Le régime de l'exercice du jour, écrit en base comme le lit `RegisterLib::isCashReceiptsByDate()`. */
	private function setAccountingMode(string $accountingMode): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['accountingMode' => $accountingMode]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
