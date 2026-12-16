<?php
namespace cash;

/**
 * Les modes créés par la structure dont les règlements entrent aussi dans un cahier « Carte bancaire »
 * (chantier caisse, lot cb-multiples, décidé le 2026-12-08). Le cahier garde son mode, qui fixe son compte, ses
 * frais et son refus des apports ; il en reçoit d'autres, que la structure coche dans son paramétrage.
 *
 * Un mode n'est reçu que par un cahier (`UNIQUE [paymentMethod]`), et jamais quand un cahier actif l'a pour mode.
 */
class RegisterMethodLib extends RegisterMethodCrud {

	/**
	 * Lu une fois par processus et par structure : chaque suggestion d'un cahier pose ses modes, et un même
	 * processus traverse plusieurs structures (`StructureLib::runAll()`). Chaque écriture de ce Lib l'efface.
	 *
	 * @var array<int, array<int, list<int>>>
	 */
	private static array $methodsByStructure = [];

	/**
	 * Les modes reçus, par cahier.
	 *
	 * @return array<int, list<int>>
	 */
	public static function getByStructure(): array {

		$eStructure = \structure\Structure::getConnected();

		if(array_key_exists($eStructure['id'], self::$methodsByStructure) === FALSE) {

			$methods = [];

			foreach(RegisterMethod::model()
				->select(['register', 'paymentMethod'])
				->sort(['id' => SORT_ASC])
				->getCollection() as $eRegisterMethod) {
				$methods[$eRegisterMethod['register']['id']][] = $eRegisterMethod['paymentMethod']['id'];
			}

			self::$methodsByStructure[$eStructure['id']] = $methods;

		}

		return self::$methodsByStructure[$eStructure['id']];

	}

	/** @return list<int> */
	public static function getByRegister(Register $eRegister): array {

		return self::getByStructure()[$eRegister['id']] ?? [];

	}

	/** Les modes que reçoit un cahier, quel que soit leur état : un mode désactivé depuis reste reçu. */
	public static function getMethodsByRegister(Register $eRegister): \Collection {

		return \payment\MethodLib::askCollection(self::getByRegister($eRegister), \structure\Structure::getConnected());

	}

	/** @return list<int> */
	public static function getAll(): array {

		return array_merge(...array_values(self::getByStructure()));

	}

	/** Le cahier qui reçoit ce mode, vide s'il n'est reçu nulle part. */
	public static function getReceiver(\payment\Method $eMethod): Register {

		foreach(self::getByStructure() as $register => $methods) {

			if(in_array($eMethod['id'], $methods, TRUE)) {
				return RegisterLib::getById($register);
			}

		}

		return new Register();

	}

	/**
	 * La même question relue dans la transaction de l'appelant, sans le cache : un autre cahier a pu cocher le
	 * mode depuis l'affichage.
	 */
	public static function isReceivedElsewhere(\payment\Method $eMethod, Register $eRegister): bool {

		return RegisterMethod::model()
			->wherePaymentMethod($eMethod)
			->whereRegister('!=', $eRegister, if: $eRegister->notEmpty())
			->option('for-update')
			->exists();

	}

	/**
	 * Aligne les modes reçus du cahier sur `$methods`, dans la transaction de l'appelant, et rend ce qui a changé.
	 *
	 * @param list<int> $methods
	 * @return array{added: list<int>, removed: list<int>}
	 */
	public static function synchronize(Register $eRegister, array $methods): array {

		$cRegisterMethod = RegisterMethod::model()
			->select(['id', 'paymentMethod'])
			->whereRegister($eRegister)
			->option('for-update')
			->getCollection();

		$before = [];

		foreach($cRegisterMethod as $eRegisterMethod) {
			$before[$eRegisterMethod['id']] = $eRegisterMethod['paymentMethod']['id'];
		}

		$added = array_values(array_diff($methods, $before));
		$removed = array_values(array_diff($before, $methods));

		foreach($cRegisterMethod as $eRegisterMethod) {
			if(in_array($eRegisterMethod['paymentMethod']['id'], $removed, TRUE)) {
				self::delete($eRegisterMethod);
			}
		}

		foreach($added as $method) {
			self::create(new RegisterMethod([
				'register' => $eRegister,
				'paymentMethod' => new \payment\Method(['id' => $method]),
			]));
		}

		return ['added' => $added, 'removed' => $removed];

	}

	/**
	 * Les cahiers désactivés, supprimés ou vidés par la remise à zéro rendent leurs modes, qui redeviennent libres.
	 *
	 * @return list<int> les modes rendus
	 */
	public static function deleteByRegisters(array $registers): array {

		if($registers === []) {
			return [];
		}

		$cRegisterMethod = RegisterMethod::model()
			->select(['id', 'paymentMethod'])
			->whereRegister('IN', $registers)
			->getCollection();

		$methods = [];

		foreach($cRegisterMethod as $eRegisterMethod) {
			$methods[] = $eRegisterMethod['paymentMethod']['id'];
			self::delete($eRegisterMethod);
		}

		return $methods;

	}

	public static function create(RegisterMethod $e): void {

		parent::create($e);

		self::deleteCache();

	}

	public static function delete(RegisterMethod $e): void {

		parent::delete($e);

		self::deleteCache();

	}

	public static function deleteCache(): void {

		unset(self::$methodsByStructure[\structure\Structure::getConnected()['id']]);

	}

}
?>
