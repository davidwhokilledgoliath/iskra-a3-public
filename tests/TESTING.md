# Testing Guide — Iskra Platform

## Overview

The **Iskra** test suite uses **native PHP scripts** rather than external frameworks such as PHPUnit or Composer dependencies. This approach keeps the tests lightweight, easy to inspect in the browser, and reliable in shared hosting environments without requiring external package managers.

## Directory Structure

Tests are organized into focused native PHP scripts inside `tests/tests/`, grouped by general/database checks and by user role:

* **General, Database & Core Validation**
  * `DatabaseSchemaAndConnectionTest.php` — verifies PostgreSQL connection, `SET search_path TO "Iskra"`, and presence of required tables (`users`, `workshops`, `workshop_volunteers`, `workshop_enrollments`, `students`)
  * `UserTest.php` — user model and authentication/role checks
  * `WorkshopTest.php` — workshop structure, required fields, and empty default descriptive fields (`goals`, `volunteer_guidelines`, `materials`)
  * `SecurityAndInputValidationTest.php` — HTML output escaping (`htmlspecialchars`) and input/ID normalization
* **Volunteer (`VOLUNTEER`)**
  * `VolunteerAuthRoleTest.php` — role validation and name initials formatting
  * `VolunteerAssignedWorkshopsTest.php` — filtering workshops assigned to a volunteer and handling empty lists
  * `VolunteerAssignmentTest.php` — preventing duplicate assignments and removing volunteers cleanly
  * `VolunteerObservationTest.php` — validating non-empty observation notes and context IDs
  * `VolunteerPermissionsTest.php` — role permission boundaries for volunteers
* **Coordinator (`COORDINATOR`)**
  * `CoordinatorUserCreationTest.php` — password hashing (`password_hash`), required user fields, and role validation
  * `CoordinatorWorkshopCreationTest.php` — required workshop fields and clean initialization of optional fields
  * `CoordinatorSessionCancellationTest.php` — dependency cleanup (`workshop_enrollments`, `workshop_volunteers`), workshop removal, and cancellation reason fallback
  * `CoordinatorLogisticsTest.php` — room, day, and time validation
* **Teacher (`TEACHER`)**
  * `TeacherAuthRoleTest.php` — role validation and name initials formatting
  * `TeacherAssignedClassesTest.php` — filtering classes assigned to a teacher and handling empty lists
  * `TeacherClassInfoTest.php` — updating and clearing `goals`, `volunteer_guidelines`, and `materials`
  * `TeacherAttendanceTest.php` — attendance status validation, counts, and target IDs
  * `TeacherPermissionsTest.php` — role permission boundaries for teachers

## Running the Tests

1. Place the test files inside `tests/tests/`.
2. Open a test script directly in the browser using the project URL, for example:
   `http://<host>/~<user>/iskra/tests/tests/DatabaseSchemaAndConnectionTest.php`
3. Check the individual test lines (`PASS` / `FAIL`) and the summary count at the bottom of the output.

## Key Bugs & Edge Cases Covered

* **Database & Schema Verification:** Checks that the PostgreSQL connection works and that the `"Iskra"` schema contains the core application tables.
* **Workshop Default Fields:** Confirms new workshops start with empty `goals`, `volunteer_guidelines`, and `materials` instead of unexpected defaults or missing columns.
* **Session & Redirect Handling:** Prevents full-page authentication redirects from breaking direct test execution in subdirectories.
* **Cascading Session Cancellation:** Ensures cancelling a workshop cleans up related enrollments and volunteer assignments before removing the workshop.
* **Role Boundaries & Input Safety:** Validates permissions across `COORDINATOR`, `TEACHER`, and `VOLUNTEER`, along with input trimming, ID casting, and XSS escaping.

## Environment Notes

* The application runs on **PostgreSQL** with the **`Iskra`** schema (`SET search_path TO "Iskra"`).
* Role and validation tests use isolated/in-memory data so they can be run repeatedly without side effects, while `DatabaseSchemaAndConnectionTest.php` verifies live database connectivity and schema structure.