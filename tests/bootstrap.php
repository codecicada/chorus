<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Unit tests run without Nextcloud. nextcloud/ocp provides the OCP interfaces.
require_once __DIR__ . '/../vendor/autoload.php';
// Private OC\ interfaces that some OCP interfaces extend.
require_once __DIR__ . '/stubs/OC/Hooks/Emitter.php';
// Nextcloud's private unified search classes; the Search provider mocks them.
foreach (['Search/FilterCollection', 'Search/SearchQuery', 'Search/SearchComposer', 'AppFramework/Bootstrap/ServiceRegistration', 'AppFramework/Bootstrap/RegistrationContext', 'AppFramework/Bootstrap/Coordinator'] as $stub) {
	require_once __DIR__ . '/stubs/OC/' . $stub . '.php';
}
// Stubs of the Notes app, which nextcloud/ocp does not ship; the Notes provider mocks them.
foreach (glob(__DIR__ . '/stubs/OCA/Notes/Service/*.php') ?: [] as $stub) {
	require_once $stub;
}
// Stubs of the Deleted files app; the Trash provider mocks them. ITrashManager uses ITrashItem.
foreach (['Trash/ITrashItem', 'Trash/ITrashManager'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Files_Trashbin/' . $stub . '.php';
}
// Stubs of the Versions app; the Versions provider mocks them. The backend first: the manager extends it.
foreach (['IVersion', 'IMetadataVersion', 'IVersionBackend', 'IVersionManager'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Files_Versions/Versions/' . $stub . '.php';
}
// Stubs of the Deck app; the Deck provider mocks them. Exceptions first: later stubs extend them.
foreach (['StatusException', 'NoPermissionException', 'BadRequestException', 'NotFoundException', 'Model/OptionalNullableValue', 'Db/Card', 'Db/Stack', 'Service/BoardService', 'Service/StackService', 'Service/CardService', 'Service/CommentService', 'Service/AssignmentService'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Deck/' . $stub . '.php';
}
// Stubs of the Talk app; the Talk provider mocks them. Classes that others use come first.
foreach (['Exceptions/RoomNotFoundException', 'Exceptions/ParticipantNotFoundException', 'Exceptions/ReactionAlreadyExistsException', 'Exceptions/ReactionNotSupportedException', 'Exceptions/ReactionOutOfContextException', 'Webinary', 'Model/Attendee', 'Room', 'Participant', 'Model/Message', 'Manager', 'Config', 'Model/InvitationList', 'RoomPresets/Parameter', 'RoomPresets/DefaultPreset', 'RoomPresets/Forced', 'Service/InvitationService', 'Service/ParticipantService', 'Service/RoomService', 'Chat/ChatManager', 'Chat/MessageParser', 'Chat/Notifier', 'Chat/ReactionManager'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Talk/' . $stub . '.php';
}
// Stubs of the News app; the News provider mocks them. Exceptions first: later stubs throw them.
foreach (['Service/Exceptions/ServiceException', 'Service/Exceptions/ServiceNotFoundException', 'Service/Exceptions/ServiceConflictException', 'Service/Exceptions/ServiceValidationException', 'Db/ListType', 'Db/Item', 'Db/Feed', 'Db/Folder', 'Db/Filter', 'Service/ItemServiceV2', 'Service/FeedServiceV2', 'Service/FolderServiceV2', 'Service/FilterService'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/News/' . $stub . '.php';
}
// Stubs of the Collectives app; the Collectives provider mocks them. Exceptions first.
foreach (['Service/ServiceException', 'Service/NotFoundException', 'Service/NotPermittedException', 'Service/MissingDependencyException', 'Db/Collective', 'Model/PageInfo', 'Service/CollectiveService', 'Service/PageService'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Collectives/' . $stub . '.php';
}
// Stubs of the Tables app; the Tables provider mocks them. Classes that others use come first.
foreach (['Errors/InternalError', 'Errors/NotFoundError', 'Errors/PermissionError', 'Errors/BadRequestError', 'Service/ValueObject/ViewColumnInformation', 'Db/Table', 'Db/View', 'Db/Column', 'Db/Row2', 'Model/RowDataInput', 'Service/TableService', 'Service/ViewService', 'Service/ColumnService', 'Service/RowService', 'Service/PermissionsService'] as $stub) {
	require_once __DIR__ . '/stubs/OCA/Tables/' . $stub . '.php';
}
