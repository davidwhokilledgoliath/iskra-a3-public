--
-- PostgreSQL database dump
--

\restrict Xg4JwOa2bSI19hArkqNWbx1ssc3wtH4rUHQtcCcinjMHrP9YJtSU9ejjIKtzAFv

-- Dumped from database version 17.12
-- Dumped by pg_dump version 18.7

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: Iskra; Type: SCHEMA; Schema: -; Owner: iskra
--

CREATE SCHEMA "Iskra";


ALTER SCHEMA "Iskra" OWNER TO iskra;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: iskra
--

-- *not* creating schema, since initdb creates it


ALTER SCHEMA public OWNER TO iskra;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: attendances; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".attendances (
    id integer NOT NULL,
    workshop_id integer NOT NULL,
    student_id integer NOT NULL,
    date date NOT NULL,
    status character varying(10) DEFAULT 'present'::character varying NOT NULL,
    CONSTRAINT attendances_status_check CHECK (((status)::text = ANY (ARRAY[('present'::character varying)::text, ('absent'::character varying)::text])))
);


ALTER TABLE "Iskra".attendances OWNER TO iskra;

--
-- Name: attendances_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".attendances_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".attendances_id_seq OWNER TO iskra;

--
-- Name: attendances_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".attendances_id_seq OWNED BY "Iskra".attendances.id;


--
-- Name: cooking_activities; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".cooking_activities (
    id integer NOT NULL,
    workshop_id integer NOT NULL,
    title character varying(150) NOT NULL,
    pedagogical_description text NOT NULL,
    servings integer NOT NULL,
    recipe_title character varying(150),
    recipe_instructions text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT cooking_activities_servings_check CHECK (((servings >= 1) AND (servings <= 200)))
);


ALTER TABLE "Iskra".cooking_activities OWNER TO iskra;

--
-- Name: cooking_activities_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".cooking_activities_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".cooking_activities_id_seq OWNER TO iskra;

--
-- Name: cooking_activities_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".cooking_activities_id_seq OWNED BY "Iskra".cooking_activities.id;


--
-- Name: cooking_activity_ingredients; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".cooking_activity_ingredients (
    id integer NOT NULL,
    cooking_activity_id integer NOT NULL,
    ingredient_name character varying(150) NOT NULL,
    quantity numeric(10,2) NOT NULL,
    unit character varying(40) NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    CONSTRAINT cooking_activity_ingredients_quantity_check CHECK ((quantity > (0)::numeric))
);


ALTER TABLE "Iskra".cooking_activity_ingredients OWNER TO iskra;

--
-- Name: cooking_activity_ingredients_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".cooking_activity_ingredients_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".cooking_activity_ingredients_id_seq OWNER TO iskra;

--
-- Name: cooking_activity_ingredients_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".cooking_activity_ingredients_id_seq OWNED BY "Iskra".cooking_activity_ingredients.id;


--
-- Name: observations; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".observations (
    id integer NOT NULL,
    student_id integer NOT NULL,
    author_id integer NOT NULL,
    workshop_id integer NOT NULL,
    note_type character varying(20) NOT NULL,
    category_tag character varying(50) NOT NULL,
    content text NOT NULL,
    status character varying(10) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    rejection_feedback text,
    CONSTRAINT observations_note_type_check CHECK (((note_type)::text = ANY (ARRAY[('works'::character varying)::text, ('avoid'::character varying)::text, ('communicate'::character varying)::text]))),
    CONSTRAINT observations_status_check CHECK (((status)::text = ANY (ARRAY[('pending'::character varying)::text, ('approved'::character varying)::text, ('rejected'::character varying)::text])))
);


ALTER TABLE "Iskra".observations OWNER TO iskra;

--
-- Name: observations_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".observations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".observations_id_seq OWNER TO iskra;

--
-- Name: observations_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".observations_id_seq OWNED BY "Iskra".observations.id;


--
-- Name: students; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".students (
    id integer NOT NULL,
    name character varying(100) NOT NULL,
    age integer NOT NULL,
    group_name character varying(50) DEFAULT 'Group A'::character varying,
    support_tag character varying(100) DEFAULT NULL::character varying,
    support_notes text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    guardian_name character varying(255),
    guardian_phone character varying(50),
    guardian_email character varying(255),
    status character varying(20) DEFAULT 'ACTIVE'::character varying,
    enrolled_since date DEFAULT CURRENT_DATE
);


ALTER TABLE "Iskra".students OWNER TO iskra;

--
-- Name: students_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".students_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".students_id_seq OWNER TO iskra;

--
-- Name: students_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".students_id_seq OWNED BY "Iskra".students.id;


--
-- Name: users; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".users (
    id integer NOT NULL,
    name character varying(100) NOT NULL,
    email character varying(100) NOT NULL,
    password_hash character varying(255) NOT NULL,
    role character varying(20) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    phone character varying(50),
    active_until date DEFAULT '2027-06-30'::date,
    CONSTRAINT users_role_check CHECK (((role)::text = ANY (ARRAY[('VOLUNTEER'::character varying)::text, ('TEACHER'::character varying)::text, ('COORDINATOR'::character varying)::text])))
);


ALTER TABLE "Iskra".users OWNER TO iskra;

--
-- Name: users_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".users_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".users_id_seq OWNER TO iskra;

--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".users_id_seq OWNED BY "Iskra".users.id;


--
-- Name: workshop_enrollments; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".workshop_enrollments (
    workshop_id integer NOT NULL,
    student_id integer NOT NULL
);


ALTER TABLE "Iskra".workshop_enrollments OWNER TO iskra;

--
-- Name: workshop_volunteers; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".workshop_volunteers (
    workshop_id integer NOT NULL,
    volunteer_id integer NOT NULL
);


ALTER TABLE "Iskra".workshop_volunteers OWNER TO iskra;

--
-- Name: workshops; Type: TABLE; Schema: Iskra; Owner: iskra
--

CREATE TABLE "Iskra".workshops (
    id integer NOT NULL,
    name character varying(100) NOT NULL,
    room character varying(50) NOT NULL,
    schedule_day character varying(20) NOT NULL,
    schedule_time character varying(20) NOT NULL,
    teacher_id integer,
    activity_code character varying(32),
    code_expires_at timestamp without time zone
);


ALTER TABLE "Iskra".workshops OWNER TO iskra;

--
-- Name: workshops_id_seq; Type: SEQUENCE; Schema: Iskra; Owner: iskra
--

CREATE SEQUENCE "Iskra".workshops_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE "Iskra".workshops_id_seq OWNER TO iskra;

--
-- Name: workshops_id_seq; Type: SEQUENCE OWNED BY; Schema: Iskra; Owner: iskra
--

ALTER SEQUENCE "Iskra".workshops_id_seq OWNED BY "Iskra".workshops.id;


--
-- Name: attendances id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".attendances ALTER COLUMN id SET DEFAULT nextval('"Iskra".attendances_id_seq'::regclass);


--
-- Name: cooking_activities id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activities ALTER COLUMN id SET DEFAULT nextval('"Iskra".cooking_activities_id_seq'::regclass);


--
-- Name: cooking_activity_ingredients id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activity_ingredients ALTER COLUMN id SET DEFAULT nextval('"Iskra".cooking_activity_ingredients_id_seq'::regclass);


--
-- Name: observations id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".observations ALTER COLUMN id SET DEFAULT nextval('"Iskra".observations_id_seq'::regclass);


--
-- Name: students id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".students ALTER COLUMN id SET DEFAULT nextval('"Iskra".students_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".users ALTER COLUMN id SET DEFAULT nextval('"Iskra".users_id_seq'::regclass);


--
-- Name: workshops id; Type: DEFAULT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshops ALTER COLUMN id SET DEFAULT nextval('"Iskra".workshops_id_seq'::regclass);


--
-- Name: attendances attendances_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".attendances
    ADD CONSTRAINT attendances_pkey PRIMARY KEY (id);


--
-- Name: cooking_activities cooking_activities_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activities
    ADD CONSTRAINT cooking_activities_pkey PRIMARY KEY (id);


--
-- Name: cooking_activity_ingredients cooking_activity_ingredients_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activity_ingredients
    ADD CONSTRAINT cooking_activity_ingredients_pkey PRIMARY KEY (id);


--
-- Name: observations observations_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".observations
    ADD CONSTRAINT observations_pkey PRIMARY KEY (id);


--
-- Name: students students_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".students
    ADD CONSTRAINT students_pkey PRIMARY KEY (id);


--
-- Name: attendances unique_attendance; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".attendances
    ADD CONSTRAINT unique_attendance UNIQUE (workshop_id, student_id, date);


--
-- Name: users users_email_key; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".users
    ADD CONSTRAINT users_email_key UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: workshop_enrollments workshop_enrollments_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_enrollments
    ADD CONSTRAINT workshop_enrollments_pkey PRIMARY KEY (workshop_id, student_id);


--
-- Name: workshop_volunteers workshop_volunteers_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_volunteers
    ADD CONSTRAINT workshop_volunteers_pkey PRIMARY KEY (workshop_id, volunteer_id);


--
-- Name: workshops workshops_activity_code_key; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshops
    ADD CONSTRAINT workshops_activity_code_key UNIQUE (activity_code);


--
-- Name: workshops workshops_pkey; Type: CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshops
    ADD CONSTRAINT workshops_pkey PRIMARY KEY (id);


--
-- Name: attendances attendances_student_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".attendances
    ADD CONSTRAINT attendances_student_id_fkey FOREIGN KEY (student_id) REFERENCES "Iskra".students(id) ON DELETE CASCADE;


--
-- Name: attendances attendances_workshop_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".attendances
    ADD CONSTRAINT attendances_workshop_id_fkey FOREIGN KEY (workshop_id) REFERENCES "Iskra".workshops(id) ON DELETE CASCADE;


--
-- Name: cooking_activities cooking_activities_workshop_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activities
    ADD CONSTRAINT cooking_activities_workshop_id_fkey FOREIGN KEY (workshop_id) REFERENCES "Iskra".workshops(id) ON DELETE CASCADE;


--
-- Name: cooking_activity_ingredients cooking_activity_ingredients_cooking_activity_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".cooking_activity_ingredients
    ADD CONSTRAINT cooking_activity_ingredients_cooking_activity_id_fkey FOREIGN KEY (cooking_activity_id) REFERENCES "Iskra".cooking_activities(id) ON DELETE CASCADE;


--
-- Name: observations observations_author_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".observations
    ADD CONSTRAINT observations_author_id_fkey FOREIGN KEY (author_id) REFERENCES "Iskra".users(id) ON DELETE CASCADE;


--
-- Name: observations observations_student_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".observations
    ADD CONSTRAINT observations_student_id_fkey FOREIGN KEY (student_id) REFERENCES "Iskra".students(id) ON DELETE CASCADE;


--
-- Name: observations observations_workshop_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".observations
    ADD CONSTRAINT observations_workshop_id_fkey FOREIGN KEY (workshop_id) REFERENCES "Iskra".workshops(id) ON DELETE CASCADE;


--
-- Name: workshop_enrollments workshop_enrollments_student_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_enrollments
    ADD CONSTRAINT workshop_enrollments_student_id_fkey FOREIGN KEY (student_id) REFERENCES "Iskra".students(id) ON DELETE CASCADE;


--
-- Name: workshop_enrollments workshop_enrollments_workshop_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_enrollments
    ADD CONSTRAINT workshop_enrollments_workshop_id_fkey FOREIGN KEY (workshop_id) REFERENCES "Iskra".workshops(id) ON DELETE CASCADE;


--
-- Name: workshop_volunteers workshop_volunteers_volunteer_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_volunteers
    ADD CONSTRAINT workshop_volunteers_volunteer_id_fkey FOREIGN KEY (volunteer_id) REFERENCES "Iskra".users(id) ON DELETE CASCADE;


--
-- Name: workshop_volunteers workshop_volunteers_workshop_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshop_volunteers
    ADD CONSTRAINT workshop_volunteers_workshop_id_fkey FOREIGN KEY (workshop_id) REFERENCES "Iskra".workshops(id) ON DELETE CASCADE;


--
-- Name: workshops workshops_teacher_id_fkey; Type: FK CONSTRAINT; Schema: Iskra; Owner: iskra
--

ALTER TABLE ONLY "Iskra".workshops
    ADD CONSTRAINT workshops_teacher_id_fkey FOREIGN KEY (teacher_id) REFERENCES "Iskra".users(id) ON DELETE SET NULL;


--
-- Name: SCHEMA public; Type: ACL; Schema: -; Owner: iskra
--

REVOKE USAGE ON SCHEMA public FROM PUBLIC;


--
-- PostgreSQL database dump complete
--

\unrestrict Xg4JwOa2bSI19hArkqNWbx1ssc3wtH4rUHQtcCcinjMHrP9YJtSU9ejjIKtzAFv

