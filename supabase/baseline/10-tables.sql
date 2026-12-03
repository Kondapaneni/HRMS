-- Catalog-derived schema-only snapshot; no table rows, passwords or Vault secret values.
-- For clean isolated bootstrap only. Never apply over production.
CREATE TABLE private_storage.avatar_files (
  kind text NOT NULL,
  owner_id uuid NOT NULL,
  storage_key text NOT NULL,
  display_url text GENERATED ALWAYS AS (((((('/api/media/avatars/'::text || kind) || '/'::text) || (owner_id)::text) || '/'::text) || split_part(split_part(storage_key, '/'::text, 2), '.'::text, 1))) STORED
);

CREATE TABLE private_storage.candidate_file_tickets (
  token_hash text NOT NULL,
  operation text NOT NULL,
  object_key text NOT NULL,
  byte_count integer,
  content_hash text,
  expires_at timestamp with time zone DEFAULT (now() + '00:01:30'::interval) NOT NULL,
  consumed_at timestamp with time zone
);

CREATE TABLE private_storage.media_file_tickets (
  token_hash text NOT NULL,
  operation text NOT NULL,
  bucket text NOT NULL,
  object_key text NOT NULL,
  mime text NOT NULL,
  byte_count integer,
  content_hash text,
  expires_at timestamp with time zone DEFAULT (now() + '00:01:30'::interval) NOT NULL,
  consumed_at timestamp with time zone
);

CREATE TABLE public.application_timeline (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  application_id uuid NOT NULL,
  status_change text NOT NULL,
  notes text,
  created_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.applications (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  job_id uuid NOT NULL,
  candidate_id uuid NOT NULL,
  resume_url text,
  status text DEFAULT 'Applied'::text,
  notice_period text,
  cover_note text,
  applied_date timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now(),
  offer_letter_key text,
  resume_id uuid
);

CREATE TABLE public.assessment_attempts (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  assessment_id uuid NOT NULL,
  employee_id uuid NOT NULL,
  attempt_number integer NOT NULL,
  start_time timestamp with time zone,
  end_time timestamp with time zone,
  status text,
  answers_data jsonb DEFAULT '{}'::jsonb,
  score numeric,
  total_marks numeric,
  percentage numeric,
  passed boolean,
  submit_reason text,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.assessments (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  title text NOT NULL,
  department text,
  duration_minutes integer,
  passing_percentage numeric,
  max_attempts integer,
  marks_per_question numeric,
  randomize_questions boolean DEFAULT false,
  randomize_options boolean DEFAULT false,
  result_visibility text,
  assessment_date date,
  selected_questions jsonb,
  assigned_employee_ids jsonb,
  status text,
  questions_count integer,
  created_by uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.assets (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  name text NOT NULL,
  category text,
  serial_number text,
  status text,
  assigned_to uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.attendance (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "employeeId" uuid NOT NULL,
  date date NOT NULL,
  "checkIn" timestamp without time zone,
  "checkOut" timestamp without time zone,
  hours numeric(8,2) DEFAULT 0,
  status text DEFAULT 'absent'::text NOT NULL,
  "isRegularized" boolean DEFAULT false,
  "checkInPhoto" text,
  "checkOutPhoto" text,
  "checkInLat" double precision,
  "checkInLng" double precision,
  "checkInAddress" text,
  "checkOutLat" double precision,
  "checkOutLng" double precision,
  "checkOutAddress" text,
  "createdAt" timestamp with time zone DEFAULT now(),
  "updatedAt" timestamp with time zone DEFAULT now()
);

CREATE TABLE public.attendance_punches (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "attendanceId" uuid NOT NULL,
  "employeeId" uuid NOT NULL,
  "punchTime" timestamp without time zone NOT NULL,
  latitude double precision,
  longitude double precision,
  address text,
  photo text
);

CREATE TABLE public.audit_logs (
  audit_id uuid DEFAULT gen_random_uuid() NOT NULL,
  module_name text,
  entity_type text,
  entity_id text,
  action_type text,
  actor_user_id uuid,
  actor_name text,
  actor_role text,
  target_employee_id uuid,
  target_employee_name text,
  previous_values jsonb,
  new_values jsonb,
  changed_fields jsonb,
  "timestamp" timestamp with time zone DEFAULT now(),
  ip_address text,
  browser_information text,
  session_id text
);

CREATE TABLE public.auth_sessions (
  token_id text NOT NULL,
  user_id uuid NOT NULL,
  auth_version bigint NOT NULL,
  purpose text NOT NULL,
  expires_at timestamp with time zone NOT NULL,
  revoked_at timestamp with time zone,
  created_at timestamp with time zone DEFAULT now() NOT NULL
);

CREATE TABLE public.branches (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  name text NOT NULL
);

CREATE TABLE public.candidate_documents (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  candidate_id uuid NOT NULL,
  document_type text NOT NULL,
  file_name text,
  file_path text,
  status text DEFAULT 'pending'::text,
  uploaded_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.candidate_profiles (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  user_id uuid NOT NULL,
  phone text,
  address text,
  current_title text,
  experience text,
  resume_url text,
  avatar_url text,
  documents_tab_seen_at timestamp with time zone,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.candidate_resumes (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  candidate_id uuid NOT NULL,
  storage_key text NOT NULL,
  display_name text NOT NULL,
  active boolean DEFAULT true NOT NULL,
  is_primary boolean DEFAULT false NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL
);

CREATE TABLE public.company_holidays (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "holidayDate" date NOT NULL,
  "holidayName" text NOT NULL,
  "holidayImage" text,
  "isActive" integer DEFAULT 1 NOT NULL
);

CREATE TABLE public.department_question_bank (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  department text,
  question_type text,
  question_text text NOT NULL,
  options jsonb DEFAULT '[]'::jsonb,
  correct_option integer,
  correct_options jsonb,
  created_by uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.email_queue (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  to_email text NOT NULL,
  subject text NOT NULL,
  body text NOT NULL,
  status text DEFAULT 'pending'::text NOT NULL,
  created_at timestamp with time zone DEFAULT now(),
  attempt_count integer DEFAULT 0 NOT NULL,
  next_attempt_at timestamp with time zone DEFAULT now() NOT NULL,
  claimed_at timestamp with time zone,
  claim_token uuid,
  sent_at timestamp with time zone,
  last_error_code text
);

CREATE TABLE public.employee (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "userId" uuid,
  "employeeId" text NOT NULL,
  "firstName" text NOT NULL,
  "lastName" text DEFAULT ''::text,
  email text,
  phone text,
  address text,
  gender text,
  "maritalStatus" text,
  nationality text,
  "dateOfBirth" date,
  "bloodGroup" text,
  "workEmail" text,
  "panNumber" text,
  department text,
  "position" text,
  branch uuid,
  salary numeric(14,2),
  "employmentType" text,
  "noticePeriod" text,
  "shiftTime" text,
  "workMode" text,
  "weekOff" text DEFAULT 'sunday'::text,
  "joinDate" date,
  "managerId" uuid,
  avatar text,
  status text DEFAULT 'active'::text NOT NULL,
  timeline jsonb DEFAULT '[]'::jsonb,
  "geoFenceEnabled" boolean DEFAULT true,
  "webAttendanceEnabled" boolean DEFAULT false,
  "emergencyContact" text,
  "emergencyPhone" text,
  "themePreference" text DEFAULT 'system'::text,
  "employmentStatus" text,
  "employmentStatusDate" date,
  "employmentStatusReason" text,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.employee_invitations (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  email text NOT NULL,
  token_hash text NOT NULL,
  profile jsonb NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  expires_at timestamp with time zone NOT NULL
);

CREATE TABLE public.employee_training_progress (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  employee_id uuid NOT NULL,
  user_id uuid,
  video_id uuid NOT NULL,
  completed boolean DEFAULT false,
  completed_at timestamp with time zone,
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.expenses (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  user_id uuid NOT NULL,
  title text NOT NULL,
  description text,
  amount numeric(14,2) NOT NULL,
  category text,
  bill_url text,
  status text DEFAULT 'pending'::text,
  remarks text,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.geofences (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  name text NOT NULL,
  latitude double precision NOT NULL,
  longitude double precision NOT NULL,
  radius numeric NOT NULL
);

CREATE TABLE public.global_settings (
  id bigint GENERATED BY DEFAULT AS IDENTITY NOT NULL,
  session_timeout integer DEFAULT 30,
  login_rate_limit_attempts integer DEFAULT 5,
  login_rate_limit_window integer DEFAULT 15,
  forgot_password_rate_limit_attempts integer DEFAULT 3,
  forgot_password_rate_limit_window integer DEFAULT 60,
  maps_rate_limit_attempts integer DEFAULT 5,
  maps_rate_limit_window integer DEFAULT 10,
  news_headlines jsonb DEFAULT '[]'::jsonb,
  maintenance_mode boolean DEFAULT false,
  maintenance_message text,
  admin_avatar text,
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.jobs (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  title text NOT NULL,
  department text,
  location text,
  type text,
  status text,
  description text,
  experience text,
  salary_min numeric,
  salary_max numeric,
  vacancy integer,
  skills text,
  qualification text,
  deadline date,
  description_pdf_url text,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.leave_balances (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "employeeId" uuid NOT NULL,
  "paidTotal" numeric DEFAULT 12,
  "paidUsed" numeric DEFAULT 0,
  "unpaidUsed" numeric DEFAULT 0
);

CREATE TABLE public.leaves (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "employeeId" uuid NOT NULL,
  "leaveType" text NOT NULL,
  "startDate" date NOT NULL,
  "endDate" date NOT NULL,
  days numeric(8,2) NOT NULL,
  reason text,
  status text DEFAULT 'pending'::text NOT NULL,
  "appliedDate" date DEFAULT CURRENT_DATE,
  "approvedBy" uuid,
  "createdAt" timestamp with time zone DEFAULT now(),
  "updatedAt" timestamp with time zone DEFAULT now()
);

CREATE TABLE public.loan_application_audit_logs (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  application_id text,
  loan_application_id uuid,
  editor_name text,
  editor_user_id uuid,
  changes jsonb,
  changes_count integer,
  created_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.loan_applications (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  application_id text,
  lead_id text,
  loan_type text,
  status text,
  form_data jsonb DEFAULT '{}'::jsonb,
  branch text,
  signatures jsonb DEFAULT '{}'::jsonb,
  created_by uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now(),
  lead_uuid uuid GENERATED ALWAYS AS ((NULLIF(btrim(lead_id), ''::text))::uuid) STORED
);

CREATE TABLE public.loan_documents (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  application_id text NOT NULL,
  slot_key text NOT NULL,
  url text NOT NULL,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now(),
  application_uuid uuid GENERATED ALWAYS AS ((application_id)::uuid) STORED
);

CREATE TABLE public.loan_leads (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  name text NOT NULL,
  phone text,
  address text,
  loan_type text,
  status text,
  branch text,
  created_by uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.mfa_backup_codes (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  user_id uuid NOT NULL,
  code_hash text NOT NULL,
  used boolean DEFAULT false NOT NULL,
  used_at timestamp with time zone
);

CREATE TABLE public.mfa_secrets (
  user_id uuid NOT NULL,
  secret text NOT NULL,
  confirmed boolean DEFAULT false,
  updated_at timestamp with time zone DEFAULT now(),
  last_used_step bigint
);

CREATE TABLE public.origination_activities (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  title text NOT NULL,
  priority text,
  start_date date,
  start_time time without time zone,
  end_date date,
  end_time time without time zone,
  all_day boolean DEFAULT false,
  address text,
  notes text,
  status text,
  created_by uuid,
  assigned_to uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.payslips (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "employeeId" uuid NOT NULL,
  month integer NOT NULL,
  year integer NOT NULL,
  "earningsJson" jsonb DEFAULT '{}'::jsonb,
  "deductionsJson" jsonb DEFAULT '{}'::jsonb,
  "detailsJson" jsonb DEFAULT '{}'::jsonb,
  "netSalary" numeric(14,2),
  status text,
  "createdAt" timestamp with time zone DEFAULT now(),
  "updatedAt" timestamp with time zone DEFAULT now()
);

CREATE TABLE public.portal_item_reads (
  user_id uuid NOT NULL,
  portal_key text NOT NULL,
  item_type text NOT NULL,
  item_id text NOT NULL,
  last_seen_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.rate_limits (
  id bigint GENERATED BY DEFAULT AS IDENTITY NOT NULL,
  ip_address text NOT NULL,
  action text NOT NULL,
  created_at timestamp with time zone DEFAULT now() NOT NULL
);

CREATE TABLE public.sale_leads (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  name text NOT NULL,
  phone text,
  address text,
  status text,
  product_type text,
  branch text,
  created_by uuid,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.shift_times (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  "shiftLabel" text NOT NULL,
  "startTime" time without time zone NOT NULL,
  "endTime" time without time zone NOT NULL
);

CREATE TABLE public.training_videos (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  title text NOT NULL,
  video_url text NOT NULL,
  created_by uuid,
  assigned_employee_ids jsonb DEFAULT '[]'::jsonb,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now()
);

CREATE TABLE public.user_feature_access (
  "userId" uuid NOT NULL,
  "canAttendance" boolean DEFAULT false,
  "canLeave" boolean DEFAULT false,
  "canPayroll" boolean DEFAULT false,
  "canExpenses" boolean DEFAULT false,
  "canEmployees" boolean DEFAULT false,
  "canRecruitment" boolean DEFAULT false,
  "canAssets" boolean DEFAULT false,
  "canLoanOrigination" boolean DEFAULT false,
  "canSalesOrigination" boolean DEFAULT false,
  "canBranchOperations" boolean DEFAULT false,
  "canAdminAssessments" boolean DEFAULT false,
  "updatedAt" timestamp with time zone DEFAULT now()
);

CREATE TABLE public.users (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  email text NOT NULL,
  password text NOT NULL,
  "firstName" text NOT NULL,
  "lastName" text DEFAULT ''::text NOT NULL,
  role text DEFAULT 'employee'::text NOT NULL,
  department text,
  "position" text,
  "isActive" boolean DEFAULT true NOT NULL,
  "forcePasswordChange" boolean DEFAULT false NOT NULL,
  "themePreference" text DEFAULT 'system'::text,
  "mfaEnabled" boolean DEFAULT false NOT NULL,
  otp_code text,
  otp_expires_at timestamp with time zone,
  reset_token text,
  reset_token_expires timestamp with time zone,
  created_at timestamp with time zone DEFAULT now(),
  updated_at timestamp with time zone DEFAULT now(),
  auth_version bigint DEFAULT 1 NOT NULL,
  activation_token_hash text,
  activation_expires_at timestamp with time zone
);
