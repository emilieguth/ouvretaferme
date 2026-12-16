<?php
namespace bank;

class Annotation extends AnnotationElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'createdBy' => ['firstName', 'lastName', 'vignette'],
		];

	}

	public static function properties(\PropertyList $l): void {

		$l->property('text')
			->addAfterCast('empty', function(?string $value): bool {
				return ($value !== NULL and $value !== '');
			});

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function canUpdate(): bool {

		$this->expects(['createdBy']);

		return (
			$this->canWrite() and
			$this->isAuthor()
		);

	}

	public function canDelete(): bool {

		$this->expects(['createdBy']);

		return (
			$this->canWrite() and
			($this->isAuthor() or \structure\Structure::getConnected()->canManage())
		);

	}

	public function isAuthor(): bool {
		return $this['createdBy']->is(\user\ConnectionLib::getOnline());
	}

}
?>
