<?php
namespace preaccounting;

/**
 * Ce que le package `preaccounting` apporte au centre de notifications, hors affichage : les
 * paiements à rapprocher qu'un relevé bancaire importé vient de faire apparaître.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`preaccounting-suggestion` → `preaccounting`) : elle ne porte
 * donc pas le suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans
 * suffixe, commentaires Ai »).
 *
 * ⚠️ Les relevés et les suggestions vivent dans la base de chaque structure (`structure_<id>`), et la
 * file les traite toutes dans un même processus : la relecture branche ses packages sur la base de la
 * structure de la tâche, jamais sur celle de la structure connectée (`on()`).
 */
class NotificationLib {

	/**
	 * Un relevé bancaire dont les opérations ont des paiements à rapprocher, `reference` portant
	 * l'import. Un par relevé, sans groupe : la synchronisation automatique importe un relevé par
	 * compte et par jour, et chaque ligne dit son compte.
	 *
	 * Émis quel que soit le chemin de l'import (relevé OFX, synchronisation bancaire, reprise par le
	 * cron au-delà de cent opérations), tous passant par `SuggestionLib::calculateSuggestionsByStructure()`.
	 * Un rapprochement né dans l'autre sens, d'une facture arrivée après son opération bancaire
	 * (`SuggestionLib::calculateForElement()`), n'est pas annoncé (tranché le 2026-09-24).
	 */
	const string SUGGESTION = 'preaccounting-suggestion';

	/**
	 * Les types que ce package émet (le détail des clés est dans `notification\NotificationLib::getTypes()`).
	 *
	 * Reçu par le seul accès complet à la comptabilité : l'écran des rapprochements exige
	 * `canManageAccounting()`, et un accès limité recevrait une notification qu'il ne peut pas ouvrir
	 * (tranché le 2026-09-24). Activé par défaut, et réservé à l'offre Pilotage comme tous
	 * les types du produit.
	 */
	public static function getTypes(): array {

		return [
			self::SUGGESTION => [
				'right' => 'accounting',
				'rightValues' => [\structure\Role::FULL],
				'feature' => 'hasAccounting',
				'family' => \notification\NotificationSetting::ACCOUNTING,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			]
		];

	}

	/**
	 * Émis pour chaque relevé traité, même sans suggestion : le compte se fait au traitement, qui se
	 * tait s'il est nul, plutôt que de faire payer à l'import la relecture de l'arbitrage.
	 */
	public static function suggested(\structure\Structure $eStructure, \bank\Import $eImport): void {

		\notification\NotificationLib::emit($eStructure, self::SUGGESTION, $eImport['id']);

	}

	/**
	 * Le relevé et le nombre de paiements à rapprocher que l'écran propose pour ses opérations, au
	 * moment du traitement. Rien à dire si ce nombre est nul : un relevé sans correspondance, ou dont
	 * les rapprochements ont été faits ou ignorés depuis l'import, ne dérange personne.
	 *
	 * Le compte suit la répartition de l'écran (`SuggestionLib::countWaitingByImport()`), qui ne propose
	 * qu'un rapprochement par opération et par document : le nombre annoncé est celui que le clic
	 * montre, et non celui des suggestions calculées.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		[$eImport, $suggestions] = \notification\NotificationLib::on($eStructure, function() use($eStructure, $reference) {

			$eImport = \bank\Import::model()
				->select([
					'id',
					'account' => ['description']
				])
				->whereId($reference)
				->get();

			if($eImport->empty()) {
				return [$eImport, 0];
			}

			return [$eImport, SuggestionLib::countWaitingByImport($eStructure, $eImport)];

		// Tous les packages des bases de structure : la répartition de l'écran lit les factures électroniques, les
		// justificatifs et la caisse, et un package que la relecture ne branche pas lève sous le cron, qui n'en déclare aucun
		}, \structure\StructureSetting::getPackages());

		if($suggestions === 0) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'suggestions' => $suggestions,
				'account' => $eImport['account']->empty() ? NULL : $eImport['account']['description']
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return NULL;

	}

	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/**
	 * ⚠️ La structure qui reçoit est passée en toutes lettres : sans elle, `urlConnected()` lirait la
	 * structure connectée, et le clic se traite sur une route du moteur, qui n'est d'aucune structure.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		// La notification compte les factures de vente et les factures électroniques d'achat du relevé
		// (`SuggestionLib::countWaitingByImport()`), qui ont chacune leur onglet : la page s'ouvre sur tous
		return \structure\StructureUi::urlConnected('/preaccounting/reconciliate', $eNotification['eStructure']).'&source=all';

	}

}
?>
