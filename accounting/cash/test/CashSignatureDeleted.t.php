<?php
namespace cash;

/**
 * Le contrôle des signatures du cahier (`CashLib::controlSignatures()`, lancé par
 * `securing/configure/signatureControl` avec `checkCash`) face à une ligne supprimée.
 *
 * Une ligne supprimée par le produit signe sa suppression (`CashLib::signDeleted()`), et le contrôle
 * recalculait toujours son dernier maillon depuis les données complètes de la ligne : chaque suppression
 * sortait en anomalie, ce qui rendait illisible la preuve d'inaltérabilité du cahier (CGI, art. 286, I,
 * 3° bis). Relevé le 14/10/2026 sur la ligne 450 d'une structure (d'après le
 * relecteur de reset-compta L2).
 *
 * Jusqu'au 18/10/2026, cette trace ne portait aucune donnée : son HMAC ne couvrait ni la ligne supprimée ni ce
 * qu'elle disait. Elle porte depuis ce que la ligne signait et son id (conformite-fiabilisation, F1-c), et les
 * traces vides déjà posées restent valides.
 *
 * Lancement : dev/test package=cash file=CashSignatureDeleted
 */
class CashSignatureDeletedTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testDeletedLineIsNotReported(): void {

		$eCash = $this->createDeletedCash();

		$this->assertFalse($this->isReported($eCash), 'la ligne supprimée par le produit n\'est pas une anomalie');

	}

	/** Contrôle du contrôle : une ligne supprimée dont le dernier maillon ne porte pas son id reste signalée. */
	public function testDeletedLineSignedWithoutItsIdIsReported(): void {

		$eCash = $this->createDeletedCash();

		\securing\SignatureLib::sign(\structure\Structure::getConnected(), \securing\Signature::CASH, $eCash['id'], CashLib::getSignatureData(CashLib::getById($eCash['id'])));

		$this->assertTrue($this->isReported($eCash), 'un maillon qui ne signe pas la suppression est signalé');

	}

	/**
	 * La preuve directe : la trace porte la ligne telle qu'elle était, son id et le statut supprimé. La donnée
	 * attendue s'écrit en clair, comparée à `CashLib::getDeletedSignatureData()` elle approuverait cette méthode,
	 * juste ou fausse.
	 */
	public function testDeleteSignsTheLineAndItsId(): void {

		$eCash = $this->createDeletedCash();
		$eCashDeleted = CashLib::getById($eCash['id']);

		$this->assertEquals(serialize([
			'id' => $eCash['id'],
			'position' => $eCashDeleted['position'],
			'register' => $eCash['register']['id'],
			'balance' => $eCashDeleted['balance'],
			'amountIncludingVat' => 20.0,
			'amountExcludingVat' => NULL,
			'vat' => NULL,
			'vatRate' => NULL,
			'type' => Cash::CREDIT,
			'date' => CashUi::getFirstDate(),
			'description' => $eCashDeleted['description'],
			'status' => Cash::DELETED,
			'source' => Cash::SELL_MANUAL,
			'cashflow' => NULL,
			'sale' => NULL,
			'invoice' => NULL,
		]), $this->getSignatureLast($eCash)['data'], 'la trace signe la ligne supprimée, son id compris');

	}

	/** Une trace posée avant le 18/10/2026, sans données, est signée et reste valide. */
	public function testEmptyTraceStaysValid(): void {

		$eCash = $this->createDeletedCash();

		\securing\SignatureLib::sign(\structure\Structure::getConnected(), \securing\Signature::CASH, $eCash['id'], []);

		$this->assertEquals(serialize([]), $this->getSignatureLast($eCash)['data'], 'le décor pose une trace vide');
		$this->assertFalse($this->isReported($eCash), 'la trace vide d\'avant le lot n\'est pas une anomalie');

	}

	/**
	 * Le HMAC couvre l'id : une trace réécrite pour désigner une autre ligne casse son maillon. C'est le contrôle de
	 * la chaîne (`hmacCash`) qui le voit, celui des lignes (`checkCash`) recalculant la donnée depuis la ligne.
	 */
	public function testTraceCoversItsId(): void {

		$eCash = $this->createDeletedCash();
		$eSignature = $this->getSignatureLast($eCash);

		$data = unserialize($eSignature['data']);
		$data['id']++;

		\securing\Signature::model()->update($eSignature, ['data' => serialize($data)]);

		ob_start();

		try {
			$anomalies = \securing\SignatureControlLib::controlHmac(\structure\Structure::getConnected(), \securing\Signature::CASH);
		} finally {
			ob_end_clean();
		}

		$this->assertTrue(array_key_exists($eSignature['id'], $anomalies), 'un id réécrit dans la trace casse son HMAC');

	}

	/** La référence du maillon, en clair, réécrite vers une autre ligne : les deux lignes sont signalées. */
	public function testRewrittenReferenceIsReported(): void {

		// La ligne qui reçoit la trace est supprimée avant l'autre : la trace détournée devient son dernier maillon
		$eCashOther = $this->createDeletedCash();
		$eCash = $this->createDeletedCash();

		\securing\Signature::model()->update($this->getSignatureLast($eCash), ['reference' => $eCashOther['id']]);

		$this->assertTrue($this->isReported($eCash), 'la ligne dont la trace a été détournée est signalée');
		$this->assertTrue($this->isReported($eCashOther), 'la ligne qui reçoit une trace qui n\'est pas la sienne aussi');

	}

	/** La suppression ne lit pas le régime, mais sa trace porte la TVA de la ligne quand il y en a une. */
	public function testDeleteIsTracedInEveryRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			\financialYear\FinancialYear::model()
				->where('startDate', '<=', CashUi::getFirstDate())
				->where('endDate', '>=', CashUi::getFirstDate())
				->update(['accountingMode' => $accountingMode]);

			\structure\Configuration::model()
				->whereStructure(\structure\Structure::getConnected())
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eCash = $this->createDeletedCash($hasVat);
			$data = unserialize($this->getSignatureLast($eCash)['data']);

			$this->assertEquals($eCash['id'], $data['id'], 'la trace porte l\'id ('.$label.')');
			$this->assertEquals($hasVat ? 20.0 : NULL, $data['vatRate'], 'et la TVA de la ligne ('.$label.')');
			$this->assertFalse($this->isReported($eCash), 'et se contrôle juste ('.$label.')');

		});

	}

	private function createDeletedCash(bool $hasVat = FALSE): Cash {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => 20.0,
			'amountExcludingVat' => $hasVat ? 16.67 : NULL,
			'hasVat' => $hasVat,
			'vat' => $hasVat ? 3.33 : NULL,
			'vatRate' => $hasVat ? 20.0 : NULL,
		]);

		CashLib::create($eCash);
		CashLib::delete(CashLib::getById($eCash['id']));

		$this->assertEquals(Cash::DELETED, CashLib::getById($eCash['id'])['status'], 'la ligne est supprimée');

		return $eCash;

	}

	private function getSignatureLast(Cash $eCash): \securing\Signature {

		return \securing\Signature::model()
			->select(\securing\Signature::getSelection())
			->whereSource(\securing\Signature::CASH)
			->whereReference($eCash['id'])
			->sort(['id' => SORT_DESC])
			->get();

	}

	/** Le contrôle écrit ses anomalies, une ligne par ligne de caisse fautive : c'est ce qu'il rend. */
	private function isReported(Cash $eCash): bool {

		ob_start();

		try {
			CashLib::controlSignatures(\structure\Structure::getConnected());
		} finally {
			$output = ob_get_clean();
		}

		return str_contains($output, '* Cash '.$eCash['id'].':');

	}

}
?>
