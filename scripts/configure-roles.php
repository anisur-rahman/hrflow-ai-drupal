<?php

/**
 * @file
 * Roles, access and demo accounts for the HR site. Safe to rerun.
 *
 * - Anonymous: nothing but the login page (internal HR site).
 * - Authenticated ("employee"): read policies, use the HR assistant.
 * - HR editor: manage, revise and translate HR policies, with the AI tools.
 * - Demo accounts "employee" and "hr.editor" (local demo passwords).
 *
 * Usage: ddev drush php:script scripts/configure-roles.php
 */

use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;

$anonymous = Role::load('anonymous');
$anonymous->revokePermission('access content')->save();

$authenticated = Role::load('authenticated');
foreach (['access content', 'use hr assistant'] as $permission) {
  $authenticated->grantPermission($permission);
}
$authenticated->save();

$editor = Role::load('hr_editor') ?? Role::create(['id' => 'hr_editor', 'label' => 'HR editor']);
$permissions = [
  // HR policies, their revisions and keywords.
  'create hr_policy content',
  'edit any hr_policy content',
  'delete any hr_policy content',
  'view hr_policy revisions',
  'revert hr_policy revisions',
  'view own unpublished content',
  'access content overview',
  'create url aliases',
  'create terms in keywords',
  'edit terms in keywords',
  // Editing UI.
  'view the administration theme',
  'access navigation',
  'access administration pages',
  'use text format basic_html',
  // Translation, including AI drafts.
  'translate hr_policy node',
  'create content translations',
  'update content translations',
  'create ai content translation',
  // AI tools in the editor and the edit form sidebar.
  'use ai ckeditor',
  'access ai content suggestion tools',
];
foreach ($permissions as $permission) {
  $editor->grantPermission($permission);
}
$editor->save();
echo 'HR editor role: ' . count($editor->getPermissions()) . " permissions\n";

// Logged-out visitors are sent to the login form.
\Drupal::configFactory()->getEditable('system.site')
  ->set('page.403', '/user/login')
  ->set('page.front', '/hr-assistant')
  ->save();

$accounts = [
  'employee' => ['employee@hrflow-demo.example', 'demo-employee', []],
  'hr.editor' => ['hr.editor@hrflow-demo.example', 'demo-hr-editor', ['hr_editor']],
];
foreach ($accounts as $name => [$mail, $password, $roles]) {
  $account = user_load_by_name($name) ?: User::create(['name' => $name, 'mail' => $mail, 'status' => 1]);
  $account->setPassword($password);
  foreach ($roles as $role) {
    $account->addRole($role);
  }
  $account->save();
  echo "Account $name (roles: " . implode(', ', $account->getRoles(TRUE) ?: ['authenticated']) . ")\n";
}
