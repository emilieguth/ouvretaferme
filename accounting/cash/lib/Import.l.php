<?php
namespace cash;

class ImportLib extends ImportCrud {

	/**
	 * Les imports de Stripe et de SumUp, quotidiens comme à la demande (`Register::acceptPartnerImport()`), s'arrêtent
	 * sans l'offre Gestion, comme celui de la banque. Rien ne se perd : l'import suivant repart de la fin du dernier,
	 * donc le premier après la reprise rattrape tout l'arrêt.
	 *
	 * Lier un cahier à son compte importe encore sans l'offre (`RegisterLib::link()`) : c'est
	 * le premier import d'un cahier, dont le refus laisserait un cahier lié et vide sans rien dire.
	 */
	public static function acceptPartnerImport(\structure\Structure $eStructure): bool {
		return $eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT);
	}

	/**
	 * Le dernier import dont la fenêtre est acquise : c'est lui qui borne le début du suivant.
	 *
	 * Un import en ERROR en est écarté volontairement, pour que sa fenêtre soit rejouée et que les
	 * mouvements qui y ont échoué soient rattrapés (cf. `TransactionLib::importFamilies()`). Ne
	 * pas s'en servir pour afficher la dernière synchronisation : un import à demi raté a bien eu
	 * lieu, et le donner pour inexistant ferait croire qu'aucune synchronisation n'a jamais tourné.
	 * C'est `getLastAttempt()` qu'il faut alors.
	 */
	public static function getLastImport(Register $eRegister, string $partner): Import {

		return Import::model()
			->select(Import::getSelection())
			->whereRegister($eRegister)
			->wherePartner($partner)
			->whereStatus('IN', [Import::FULL, Import::PARTIAL, Import::NONE])
			->sort(['endDate' => SORT_DESC])
			->get();

	}

	public static function getFirst(Register $eRegister, string $partner): Import {

		return Import::model()
			->select(Import::getSelection())
			->whereRegister($eRegister)
			->wherePartner($partner)
			->sort(['startDate' => SORT_ASC])
			->get();

	}

	/**
	 * La dernière tentative de synchronisation, quel qu'en soit le résultat — celle dont l'écran
	 * rend compte. Triée sur l'id : c'est l'ordre dans lequel les imports ont été lancés, alors que
	 * `endDate` borne une fenêtre et peut se répéter d'un import rejoué à l'autre.
	 */
	public static function getLastAttempt(Register $eRegister, string $partner): Import {

		return Import::model()
			->select(Import::getSelection())
			->whereRegister($eRegister)
			->wherePartner($partner)
			->whereStatus('!=', Import::PROCESSING)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Ce que l'import automatique du matin a à signaler, d'après les fails qu'il a levés, ou NULL. Un partenaire que le
	 * réseau n'a pas joint se rattrape le lendemain, l'import repartant du dernier import réussi (`getLastImport()`) :
	 * seul le second matin manqué d'affilée dit que la coupure dure. Tout autre échec se signale chaque fois.
	 */
	public static function getAutomaticFailure(Register $eRegister, string $partner, array $fails): ?string {

		$arguments = array_column($fails, 2);
		$networks = array_column($arguments, 'network');
		$messages = implode(', ', array_column($arguments, 'message'));

		if(count($networks) < count($arguments) or in_array(FALSE, $networks, TRUE)) {
			return $messages;
		}

		$errors = self::countAutomaticErrorsInRow($eRegister, $partner);

		if($errors < 2) {
			return NULL;
		}

		return $errors.' automatic imports failed in a row, the last one unreachable, '.$messages;

	}

	/**
	 * Les imports automatiques échoués depuis le dernier import réussi, manuel ou automatique, dans l'ordre des ids
	 * comme `getLastAttempt()`.
	 */
	private static function countAutomaticErrorsInRow(Register $eRegister, string $partner): int {

		$importSucceededId = Import::model()
			->whereRegister($eRegister)
			->wherePartner($partner)
			->whereStatus('IN', [Import::FULL, Import::PARTIAL, Import::NONE])
			->sort(['id' => SORT_DESC])
			->getValue('id');

		return Import::model()
			->whereRegister($eRegister)
			->wherePartner($partner)
			->whereStatus(Import::ERROR)
			->whereAutomatic(TRUE)
			->whereId('>', $importSucceededId, if: $importSucceededId !== NULL)
			->count();

	}

	public static function finish(Import $e, array $result, string $status): void {

		$e['result'] = $result;
		$e['status'] = $status;
		$e['processedAt'] = new \Sql('NOW()');

		self::update($e, ['result', 'status', 'processedAt', 'raw', 'rawPayouts']);

		// La synchronisation quotidienne d'un cahier ne ramène le plus souvent rien : sans cette
		// borne, le cron écrirait une ligne par jour et par cahier pour un import vide.
		if($status !== Import::NONE) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_IMPORT, [
				'register' => $e['register'],
				'partner' => $e['partner'],
				'imported' => count($result['imported'] ?? []),
				'automatic' => $e['automatic'],
				'level' => $e['automatic'] ? \securing\Log::SYSTEM : \securing\Log::USER,
			]);

		}

		$nReconciled = array_sum(array_intersect_key($result, array_flip(['reconciled', 'refunded', 'payoutReconciled', 'attached', 'cashed'])));

		if($nReconciled > 0) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_IMPORT_RECONCILIATE, [
				'register' => $e['register'],
				'partner' => $e['partner'],
				'nReconciled' => $nReconciled,
				'level' => $e['automatic'] ? \securing\Log::SYSTEM : \securing\Log::USER,
			]);

		}

	}

	public static function removePersonal(array $objects, array $properties): array {

		foreach($objects as $key => $object) {
			$objects[$key] = array_diff_key($object, array_flip($properties));
		}

		return $objects;

	}

	public static function encodeRaw(array $raw): ?string {

		$json = json_encode($raw, JSON_UNESCAPED_UNICODE);

		return (strlen($json) > CashSetting::RAW_MAX_LENGTH) ? NULL : $json;

	}

	/**
	 * Le résultat d'un import du prestataire de paiement ne garde que sa forme
	 * (`\structure\DemoLib::getJsonShape()`) : les comptes et les dates restent, les identifiants de
	 * mouvement en échec et les montants des versements deviennent vides.
	 */
	public static function anonymizeDemo(): void {

		foreach(Import::model()
			->select('id', 'result')
			->getCollection() as $eImport) {

			$eImport['result'] = \structure\DemoLib::getJsonShape($eImport['result'], ['cashed', 'attached', 'refunded', 'reconciled', 'payoutReconciled']);

			Import::model()
				->select('result')
				->update($eImport);

		}

	}

}
?>
