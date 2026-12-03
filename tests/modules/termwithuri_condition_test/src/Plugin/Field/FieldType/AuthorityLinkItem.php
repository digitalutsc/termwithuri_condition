<?php

namespace Drupal\termwithuri_condition_test\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\link\Plugin\Field\FieldType\LinkItem;

/**
 * Stand-in for controlled_access_terms' "authority_link" field type.
 *
 * Utils looks for term fields of this type by type name. The real type is a
 * link with an extra "source" column, which the module doesn't read.
 */
#[FieldType(
  id: "authority_link",
  label: new TranslatableMarkup("Authority link (test)"),
  default_widget: "link_default",
  default_formatter: "link",
)]
class AuthorityLinkItem extends LinkItem {

}
