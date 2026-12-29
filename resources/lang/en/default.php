<?php

return [

    'text_edit_details' => 'Edit My Details',
    'text_address' => 'Address Book',
    'text_welcome' => 'Welcome %s',
    'text_cart_summary' => 'You have %s items: %s',
    'text_order' => 'ORDER NOW',
    'text_edit' => 'EDIT',
    'text_set_default' => 'MAKE DEFAULT',
    'text_default_address' => 'My Default Address',
    'text_no_default_address' => 'You don\'t have a default address',
    'text_no_cart_items' => 'There are no menus added in your cart.',
    'text_charts_customers' => 'Customers',
    'text_total_customer' => 'Total Customers',

    'text_mail_admin_password_reset' => 'Password reset email to admin',
    'text_mail_admin_password_reset_request' => 'Password reset request email to admin',
    'text_mail_password_reset' => 'Password reset email to customer',
    'text_mail_password_reset_request' => 'Password reset request email to customer',
    'text_mail_registration' => 'Registration email to customer',
    'text_mail_registration_alert' => 'Registration alert email to admin',
    'text_mail_activation' => 'Registration activation email to customer',
    'text_mail_invite' => 'Invite email to staff to access the TastyIgniter Admin',
    'text_mail_invite_customer' => 'Invite email to customer to place an order',

    'text_permission_group' => 'User',
    'text_permission_customer_groups' => 'Manage customer groups',
    'text_permission_customers' => 'Create and manage customers',
    'text_permission_impersonate_staff' => 'Ability to impersonate staff members',
    'text_permission_impersonate_customers' => 'Ability to impersonate customers',
    'text_permission_user_groups' => 'Manage user groups',
    'text_permission_user_roles' => 'Manage user roles',
    'text_permission_staffs' => 'Create and manage staff members',
    'text_permission_delete_staffs' => 'Ability to delete staff members',
    'text_permission_delete_customers' => 'Ability to delete customers',

    'text_side_menu_user' => 'Staff members',
    'text_side_menu_customer' => 'Customers',
    'text_side_menu_customer_group' => 'Groups',
    'text_side_menu_user_group' => 'Groups',
    'text_side_menu_user_role' => 'Roles',

    'text_impersonating_user' => 'Impersonating user',
    'text_leave' => 'Leave',
    'text_super_admin' => 'Super Admin Account',
    'text_restaurant_details' => 'Restaurant Details',

    'label_template' => 'Mail template',
    'label_send_to' => 'Send To',
    'label_send_to_staff_group' => 'Send To User Group',
    'label_send_to_custom' => 'Send To Email Address',
    'label_allow_registration' => 'Allow customer registration',
    'label_registration_email' => 'Send Registration Email',

    'alert_logout_success' => 'You have been logged out successfully.',
    'alert_delete_account_success' => 'Your account has been deleted.',
    'alert_delete_account_password' => 'That password is not correct.',
    'alert_delete_account_impersonating' => 'Stop impersonating this customer before deleting their account.',

    'text_send_to_restaurant' => 'Restaurant email address',
    'text_send_to_location' => 'Location email address (if available)',
    'text_send_to_staff_email' => 'User email address (if available)',
    'text_send_to_customer_email' => 'Customer email address (if available)',
    'text_send_to_custom' => 'Specific email address',
    'text_send_to_staff_group' => 'User Group',
    'text_send_to_customer_group' => 'Customer Group',
    'text_send_to_all_staff' => 'All Staff members',
    'text_send_to_all_customer' => 'All Customers',
    'text_tab_user' => 'Customer registration',
    'text_tab_desc_user' => 'Configure registration email confirmation ...',

    'help_allow_registration' => 'If this is disabled customers can only be created by administrators.',
    'help_registration_email' => 'Send a confirmation mail to the customer and/or admin email after successfully account registration',

    'login' => [
        'text_title' => 'Login',
        'text_initial_setup_title' => 'Initial Setup: Admin & Restaurant Info',
        'text_password_reset_title' => 'Reset Password',
        'text_forgot_password' => 'Forgot your password?',
        'text_reset_password_title' => 'Reset your Password',
        'text_back_to_login' => 'Back to Login',

        'button_login' => 'Login',
        'button_complete_setup' => 'Complete Setup',
        'button_reset_password' => 'Reset Password',

        'label_reset_code' => 'Reset code',
        'label_email' => 'Email address',
        'label_password' => 'Password',
        'label_password_confirm' => 'Confirm Password',
        'label_remember' => 'Remember me',
        'label_newsletter' => 'Keep me up-to-date with offers by email.',
        'label_terms' => 'By clicking Register, you agree to the <a target="_blank" href="%s">Terms and Conditions</a> set out by this site, including our Cookie Use.',
        'label_i_agree' => 'I Agree',
        'label_subscribe' => 'Subscribe',

        'alert_login_failed' => 'Login failed, please try again or contact the system administrator!',
        'alert_success_reset' => 'You\'ve successfully changed your password.',
        'alert_failed_reset' => 'The reset code is either invalid or expired.',
        'alert_success_logout' => 'You are now logged out.',

        'alert_invalid_login' => 'Username and password not found!',
        'alert_login_throttled' => 'Too many sign-in attempts. Please try again in :seconds seconds.',
        'alert_account_created' => 'Account created successfully, login below!',
        'alert_account_activation' => 'An activation email has been sent to your email address.',
        'alert_email_not_verified' => 'Please verify your email address before signing in. Check your inbox for the verification link.',
        'alert_email_verified' => 'Your email address has been verified.',
        'alert_account_not_approved' => 'Your account is awaiting approval. You can sign in once the site administrator approves it.',
        'alert_account_pending_approval' => 'Your email address has been verified. Your account is awaiting approval by the site administrator.',
        'alert_verification_sent' => 'If an unverified account exists for this email address, we\'ve sent a new verification link.',
        'alert_verification_throttled' => 'Too many verification requests. Please try again later.',
        'button_resend_verification' => 'Resend verification email',
        'alert_registration_disabled' => 'Registration is currently disabled by the site administrator.',
        'alert_setup_database_password_invalid' => 'The database password does not match the one this site was installed with.',
        'alert_setup_database_password_unset' => 'The initial setup requires a database password. Set a password for the database user in your .env file, then reload this page.',
        'alert_super_admin_already_exists' => 'Super admin account already exists, please login with your existing account.',
        'alert_super_admin_created' => 'Super admin account created successfully. You can now login with your new account.',

        'label_database_password' => 'Database Password',
        'help_database_password' => 'Enter the database password from your .env file (DB_PASSWORD) to confirm you installed this site.',
        'help_create_super_admin' => 'The installation is complete! Now, create your initial super admin account and provide your restaurant’s default name and location details. This ensures you have full access to manage the system and that your site starts off with the correct business information.',

        'notify_registered_account_title' => 'Customer registered',
        'notify_registered_account' => '<b>%s</b> created an account.',
    ],

    'account' => [
        'text_no_address' => 'You don\'t have any stored address(s)',
        'text_delete' => 'DELETE',

        'button_add' => 'Add New Address',
        'button_update' => 'Update Address',

        'label_address_1' => 'Address 1',
        'label_address_2' => 'Address 2',
        'label_city' => 'City',
        'label_state' => 'State',
        'label_postcode' => 'Postcode',
        'label_country' => 'Country',

        'alert_updated_success' => 'Address added/updated successfully.',
        'alert_deleted_success' => 'Address deleted successfully.',
    ],
    'reset' => [
        'text_summary' => 'Email address you use to log in to your account We\'ll send you an email with a new password.',

        'label_email' => 'Email Address',
        'label_password' => 'Password',
        'label_password_confirm' => 'Confirm Password',
        'label_code' => 'Reset Code',

        'button_reset' => 'Reset Password',

        'alert_reset_success' => 'Password reset successfully.',
        'alert_reset_request_success' => 'If the email address exists in our system, we\'ve sent a password reset link to your email.',
        'alert_reset_failed' => 'Password reset failed, reset code is either invalid or expired.',
        'alert_activation_failed' => 'Account activation failed, please try again.',
        'alert_verification_expired' => 'This verification link has expired. Request a new one from the login page.',
    ],
    'settings' => [
        'text_password_heading' => 'Change Password',

        'button_save' => 'Save Details',

        'label_first_name' => 'First Name',
        'label_last_name' => 'Last Name',
        'label_email' => 'Email Address',
        'label_password' => 'New Password',
        'label_password_confirm' => 'New Password Confirm',
        'label_old_password' => 'Old Password',
        'label_telephone' => 'Telephone',
        'label_newsletter' => 'Keep me up-to-date with offers by email.',

        'alert_updated_success' => 'Details updated successfully.',
        'alert_email_changed_verify' => 'Your email address was changed. We\'ve sent a verification link to the new address. Please verify it before signing in again.',
    ],

    'user_groups' => [
        'text_title' => 'User Groups',
        'text_form_name' => 'User Group',
        'text_empty' => 'There are no user groups available.',
        'text_round_robin' => 'Round Robin',
        'text_load_balanced' => 'Load Balanced',

        'label_auto_assign' => 'Automatic Order Assignment',
        'label_assignment_mode' => 'Assignment Mode',
        'label_assignment_availability' => 'Assignment Availability',
        'label_load_balanced_limit' => 'Load Balanced Limit',

        'column_users' => '# Users',

        'alert_no_available_assignee' => 'No available assignee.',

        'help_auto_assign' => 'Allocate and control the number of orders assigned to user in this group.',
        'help_round_robin' => 'Assign orders to the user who are online in a circular fashion.',
        'help_load_balanced' => 'Limit the number of orders a user can handle simultaneously.',
        'help_load_balanced_limit' => 'Maximum number of orders per staff.',
        'help_assignment_availability' => 'Allow user to control their availability for automatic order assignment',
    ],

    'user_roles' => [
        'text_title' => 'User Roles',
        'text_form_name' => 'User Roles',
        'text_tab_permission' => 'Permissions',
        'text_empty' => 'There are no user roles available.',

        'label_permissions' => 'Permissions',

        'alert_unknown_permissions' => 'The following permissions are not recognised: %s',
        'alert_cannot_grant_permissions' => 'You cannot grant permissions you do not hold: %s',
        'alert_cannot_edit_own_role' => 'You cannot change your own staff role.',
    ],

    'staff' => [
        'text_title' => 'Staff members',
        'text_form_name' => 'Staff member',
        'text_filter_search' => 'Search by location, name or email.',
        'text_filter_role' => 'View all roles',
        'text_empty' => 'There are no staff members available.',
        'text_sale_permission_global_access' => 'Global Access',
        'text_sale_permission_groups' => 'Groups',
        'text_sale_permission_restricted' => 'Restricted Access',
        'text_impersonate' => 'Impersonate User',

        'column_group' => 'User Groups',
        'column_role' => 'User Roles',
        'column_location' => 'Locations',
        'column_last_login' => 'Last Login',

        'label_full_name' => 'Full Name',
        'label_restaurant_name' => 'Restaurant Name',
        'label_restaurant_email' => 'Restaurant Email',
        'label_telephone' => 'Telephone',
        'label_super_staff' => 'Super Admin',
        'label_username' => 'Username',
        'label_send_invite' => 'Send Invitation Email',
        'label_password' => 'Password',
        'label_confirm_password' => 'Password Confirm',
        'label_role' => 'Role',
        'label_group' => 'Groups',
        'label_language' => 'Language',
        'label_location' => 'Locations',
        'label_sale_permission' => 'Order and Reservation Scope',

        'help_send_invite' => 'Sends an invitation message containing a link to set a password on their account.',
        'help_super_staff' => 'Grants this user unlimited access to all areas of the system. Super user can add and manage other staff.',
        'help_role' => 'Roles define user permissions.',
        'help_groups' => 'Specify which groups the user should belong to. Segmenting agents into groups lets you easily assign orders.',
        'help_location' => 'Specify which locations the user should belong to. The user can ONLY view menus, categories, orders, and reservations attached to the selected location(s). Does not apply to super admins',
        'help_sale_permission_global_access' => 'Can view all Orders and Reservations in the Admin Panel',
        'help_sale_permission_groups' => 'Can view Orders and Reservations in their Group(s) and Orders and Reservations assigned to them',
        'help_sale_permission_restricted' => 'Can only view Orders and Reservations assigned to them',

        'alert_login_restricted' => 'Warning: You do not have the right permission to <b>access a user account</b>, please contact system administrator.',
        'alert_impersonate_success' => 'You are now impersonating staff: %s',
    ],

    'staff_status' => [
        'text_set_status' => 'Set a status',
        'text_online' => 'Online',
        'text_back_soon' => 'Back Soon',
        'text_away' => 'Away',
        'text_lunch_break' => 'On my lunch break...',
        'text_custom_status' => 'Set a custom away status',
        'text_clear_tomorrow' => 'Clear tomorrow',
        'text_clear_hours' => 'Clear in 4 hours',
        'text_clear_minutes' => 'Clear in 30 minutes',
        'text_dont_clear' => 'Don\'t Clear',
    ],

    'customer_groups' => [
        'text_title' => 'Customer Groups',
        'text_form_name' => 'Customer Group',
        'text_empty' => 'There are no customer groups available.',

        'column_customers' => '# Customers',

        'label_approval' => 'Requires Approval',

        'alert_set_default' => 'Customer group set as default',

        'help_approval' => 'Set whether new customers must be approved by an administrator before they can login. Every new customer must also verify their email address using the link sent to them.',
    ],

    'customers' => [
        'text_title' => 'Customers',
        'text_form_name' => 'Customer',
        'text_tab_general' => 'Customer',
        'text_tab_address' => 'Addresses',
        'text_filter_search' => 'Search by name or email.',
        'text_empty' => 'There are no customers available.',
        'text_subscribe' => 'Subscribe',
        'text_un_subscribe' => 'Un-subscribe',
        'text_impersonate' => 'Impersonate Customer',

        'column_full_name' => 'Full Name',
        'column_telephone' => 'Telephone',

        'button_activate' => 'Activate',

        'label_first_name' => 'First Name',
        'label_last_name' => 'Last Name',
        'label_password' => 'Password',
        'label_confirm_password' => 'Confirm Password',
        'label_telephone' => 'Telephone',
        'label_newsletter' => 'Newsletter',
        'label_send_invite' => 'Send Invitation Email',
        'label_customer_group' => 'Customer Group',
        'label_address_1' => 'Address 1',
        'label_address_2' => 'Address 2',
        'label_city' => 'City',
        'label_state' => 'State',
        'label_postcode' => 'Postcode',
        'label_country' => 'Country',

        'help_send_invite' => 'Sends an invitation message containing a link to set a password on their account.',
        'help_password' => 'Leave blank to leave password unchanged',

        'alert_login_restricted' => 'Warning: You do not have the right permission to <b>access a customer account</b>, please contact system administrator.',
        'alert_impersonate_confirm' => 'Are you sure you want to impersonate this customer? You can revert to your original state by logging out.',
        'alert_impersonate_success' => 'You are now impersonating customer: %s',
        'alert_activation_success' => 'Customer activated successfully.',
        'alert_customer_not_active' => "Cannot login user '%s' until activated.",
        'alert_customer_payment_profile_not_found' => 'Customer payment profile not found!',
    ],

    'notifications' => [
        'text_title' => 'Notifications',
        'text_filter_search' => 'Search notifications...',
        'text_empty' => 'There are no notifications available.',

        'button_mark_as_read' => 'Mark all as read',
    ],
    'mail_variables' => [
        'text_group_activation' => 'Account activation variables',
        'text_group_staff_invite' => 'Staff invitation variables',
        'text_group_customer_invite' => 'Customer invitation variables',
        'text_account_activation_link' => 'Account activation link',
        'text_invite_url' => 'Invitation link',
    ],
];
