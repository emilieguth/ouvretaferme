<?php
namespace reference;

class WebsiteDomain extends WebsiteDomainElement {

	public function canRead(): bool {
		return TRUE;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('internalDomain')
			->addAfterCast('lowercase', function(string &$domain, \PropertyList $l): bool {

				// L'ancien nom, que WebsiteLib::update() annonce quand il change.
				if($l->for === 'update') {
					$this['oldInternalDomain'] = $this['internalDomain'];
				}

				$domain = mb_strtolower($domain);
				return TRUE;

			})
			->addAfterCheck('format', function(string $domain): bool {
				return preg_match('/^[a-z0-9\_-]+$/s', $domain) > 0;
			})
			->addAfterCheck('listing', function(string $domain): bool {

				$this->expects(['structure']);

				return (\website\WebsiteLib::isInternalDomainReserved($domain, $this['structure']) === FALSE);

			});

		$l->property('domain')
			->addAfterCheck('format', function(?string $domain): bool {

				return (
					$domain === NULL or (
						preg_match('/^[a-z0-9\-\.]+$/s', $domain) > 0 and
						str_starts_with($domain, '.') === FALSE and
						str_ends_with($domain, '.') === FALSE and
						str_contains($domain, '..') === FALSE and
						str_contains($domain, '.') === TRUE
					)
				);
			})
			->addAfterCheck('reserved', function(?string $domain, \PropertyList $l): bool {

				return (
					$domain === NULL or
					// Le formulaire renvoie le domaine à chaque enregistrement : les sites que Ouvretaferme tient sous son nom gardent le leur.
					($l->for === 'update' and $domain === $this['domain']) or
					WebsiteDomainLib::isDomainReserved($domain) === FALSE
				);

			})
			->addAfterCheck('prefix', function(?string $domain): bool {

				return (
					$domain === NULL or
					preg_match('/^[a-z0-9\-]+\.([a-z0-9\-]+\.)+[a-z0-9]+$/s', $domain) > 0
				);
			});

	}

}
?>
