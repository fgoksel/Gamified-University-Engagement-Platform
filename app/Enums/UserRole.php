<?php

namespace App\Enums;

/**
 * The one account-wide role: the system admin flag (Technical Specification 6.4 and 8.2).
 *
 * Use it instead of typing the role name by hand, e.g. $user->hasRole(UserRole::Admin).
 *
 * There is no observer account (Task #168): guests watch the hall screen without a login (N12,
 * 9 November). There are no teacher and student accounts either (Task #171, accounts and roles of
 * 11 November): everyone else is described by their roles on areas, and App\Services\Powers says
 * whether they earn points or run events.
 */
enum UserRole: string
{
    /** System Administrator (UC-3.x) */
    case Admin = 'admin';
}
