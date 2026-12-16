<?php
namespace pass;

/**
 * Le prestataire de carte des tests d'abonnement, fille de PassCardProviderLib : il ne parle à aucun prestataire, et
 * tient les trois temps du débit comme le connecteur (`stripe\PassCardLib::debit()`), avec les verrous et les
 * écrivains de `pass`. L'issue de chaque débit se règle par `$outcome`, et `$between` joue un geste entre le premier
 * temps et le dernier, sous un autre verrou, comme une session concurrente. `WAITING` laisse le débit en cours, que
 * la reprise tranche ensuite par l'issue du moment.
 *
 * Il se pose dans le registre par `install()`, et `uninstall()` rend celui d'avant.
 */
class CardProviderFixture extends PassCardProviderLib {

	public static string $outcome = PassCardLib::PAID;
	public static string $failure = Payment::DECLINED;
	public static bool $unlinked = FALSE;
	public static bool $chargesPending = FALSE;
	public static bool $setupRead = TRUE;
	public static bool $forgotten = TRUE;
	public static ?\Closure $between = NULL;

	// Les montants réservés, dans l'ordre des débits, et les cartes retirées chez le prestataire
	public static array $amounts = [];
	public static array $forgets = [];

	private static ?array $registry = NULL;

	public static function install(): void {

		$property = new \ReflectionProperty(PassCardLib::class, 'passCard');

		self::$registry = $property->getValue();
		$property->setValue(NULL, [self::class]);

		self::$outcome = PassCardLib::PAID;
		self::$failure = Payment::DECLINED;
		self::$unlinked = FALSE;
		self::$chargesPending = FALSE;
		self::$setupRead = TRUE;
		self::$forgotten = TRUE;
		self::$between = NULL;
		self::$amounts = [];
		self::$forgets = [];

	}

	public static function uninstall(): void {
		new \ReflectionProperty(PassCardLib::class, 'passCard')->setValue(NULL, self::$registry);
	}

	public static function isUnlinked(\structure\Structure $eStructure): bool {
		return self::$unlinked;
	}

	public static function getName(): string {
		return 'Prestataire des tests';
	}

	public static function isChargesPending(\structure\Structure $eStructure): bool {
		return self::$chargesPending;
	}

	public static function createSetup(Pass $ePass, \user\User $eUser): string {
		return 'seti_secret_'.$ePass['id'];
	}

	public static function readSetup(Pass $ePass, string $externalId): bool {
		return self::$setupRead;
	}

	public static function debit(Payment $ePayment): string {

		$ePaymentLocked = PaymentLib::startCard($ePayment);

		if($ePaymentLocked->empty()) {
			return PassCardLib::SKIPPED;
		}

		$amount = $ePaymentLocked['cardAmount'];
		self::$amounts[] = $amount;

		if(self::$between !== NULL) {
			(self::$between)($ePaymentLocked);
		}

		return self::settle($ePayment, $amount);

	}

	// Le dernier temps, sous le verrou : l'issue réglée par `$outcome`, ou le débit laissé en cours
	private static function settle(Payment $ePayment, float $amount): string {

		Pass::model()->beginTransaction();

		try {

			$ePaymentLocked = PaymentLib::lockCard($ePayment);

			if(PaymentLib::isCardReleased($ePaymentLocked, $amount)) {
				$outcome = PassCardLib::RELEASED;
			} else if(self::$outcome === PassCardLib::WAITING) {
				Pass::model()->commit();
				return PassCardLib::WAITING;
			} else {

				$outcome = self::$outcome;

				if($outcome === PassCardLib::PAID) {

					$eSale = \selling\SaleLib::getById($ePaymentLocked['pass']['sale']['id']);
					$externalId = 'pi_carte'.$ePaymentLocked['id'];

					$ePaymentSale = new \payment\Payment([
						'method' => \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::ONLINE_CARD),
						'status' => \payment\Payment::NOT_PAID,
						'externalId' => $externalId
					]);

					\payment\PaymentTransactionLib::createForTransaction($eSale, $ePaymentSale);

					$ePaymentLocked['cardPayment'] = $ePaymentSale;
					PaymentLib::update($ePaymentLocked, ['cardPayment']);

					\payment\PaymentOnlineLib::payByPaymentIntentId($eSale, $externalId, $amount);

				}

			}

			PaymentLib::concludeCard($ePaymentLocked, $outcome, self::$failure);

		} catch(\Throwable $e) {
			Pass::model()->rollBack();
			throw $e;
		}

		Pass::model()->commit();

		return $outcome;

	}

	public static function resume(Payment $ePayment): string {

		$card = Payment::model()
			->whereId($ePayment)
			->getValue('card');

		// Illisible, la reprise de nuit tranche par l'issue du moment : refusé, ou encore illisible
		if($card === Payment::UNKNOWN) {

			if(self::$outcome !== PassCardLib::UNKNOWN) {

				Pass::model()->beginTransaction();
				PaymentLib::concludeCard(PaymentLib::lockCard($ePayment), PassCardLib::FAILED, Payment::UNREACHABLE);
				Pass::model()->commit();

				return PassCardLib::FAILED;

			}

			return PassCardLib::UNKNOWN;

		}

		if($card !== Payment::PROCESSING) {
			return PassCardLib::SKIPPED;
		}

		return self::settle($ePayment, (float)Payment::model()
			->whereId($ePayment)
			->getValue('amount'));

	}

	public static function forget(Pass $ePass): bool {

		self::$forgets[] = $ePass['cardExternalId'];

		return self::$forgotten;

	}

	public static function forgetOrphans(): void {
	}

}
?>
