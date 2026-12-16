<?php
namespace mail;

class Customize extends CustomizeElement {

	// La colonne est une chaîne ouverte aux types que les packages déclarent (CustomizeTypeLib) : le
	// générateur n'écrit donc plus ces valeurs, qui restent celles que la vente et la boutique stockent.
	const SALE_ORDER_FORM_PRIVATE = 'sale-order-form-private';
	const SALE_ORDER_FORM_PRO = 'sale-order-form-pro';
	const SALE_DELIVERY_NOTE_PRIVATE = 'sale-delivery-note-private';
	const SALE_DELIVERY_NOTE_PRO = 'sale-delivery-note-pro';
	const SALE_INVOICE_PRIVATE = 'sale-invoice-private';
	const SALE_INVOICE_PRO = 'sale-invoice-pro';
	const SALE_REMINDER_PRIVATE = 'sale-reminder-private';
	const SALE_REMINDER_PRO = 'sale-reminder-pro';
	const SALE_REMINDER_SECOND_PRIVATE = 'sale-reminder-second-private';
	const SALE_REMINDER_SECOND_PRO = 'sale-reminder-second-pro';
	const SHOP_CONFIRMED_NONE = 'shop-confirmed-none';
	const SHOP_CONFIRMED_HOME = 'shop-confirmed-home';
	const SHOP_CONFIRMED_PLACE = 'shop-confirmed-place';

	const TYPES_SELLING = [
		self::SALE_ORDER_FORM_PRIVATE, self::SALE_ORDER_FORM_PRO,
		self::SALE_DELIVERY_NOTE_PRIVATE, self::SALE_DELIVERY_NOTE_PRO,
		self::SALE_INVOICE_PRIVATE, self::SALE_INVOICE_PRO,
		self::SALE_REMINDER_PRIVATE, self::SALE_REMINDER_PRO,
		self::SALE_REMINDER_SECOND_PRIVATE, self::SALE_REMINDER_SECOND_PRO,
		self::SHOP_CONFIRMED_NONE, self::SHOP_CONFIRMED_HOME, self::SHOP_CONFIRMED_PLACE
	];

	public static function isType(string $type): bool {
		return (in_array($type, self::TYPES_SELLING, TRUE) or CustomizeTypeLib::exists($type));
	}

	public function isSelling(): bool {

		$this->expects(['type']);

		return in_array($this['type'], self::TYPES_SELLING, TRUE);

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

	public function acceptWrite(): bool {

		$this->expects(['structure', 'type']);

		if($this->isSelling()) {
			return TRUE;
		}

		return CustomizeTypeLib::accept($this['type'], $this['structure']);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('subject')
			->addAfterCheck('supported', function(?string $subject): bool {

				return ($subject === NULL or $this->isSelling() === FALSE);

			});

	}

}
?>
