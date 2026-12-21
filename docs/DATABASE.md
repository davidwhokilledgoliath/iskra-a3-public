# Estrutura da Base de Dados - Iskra MVP

## 1. Tabela: `users` (Utilizadores do Sistema)
Guarda as contas de acesso de todos os utilizadores (Voluntários, Professores e Coordenadores).
- `id` (PK, Número/UUID) — Identificador único do utilizador.
- `name` (Texto) — Nome completo.
- `email` (Texto) — E-mail para login.
- `role` (Texto / Enum: `VOLUNTEER`, `TEACHER`, `COORDINATOR`) — Papel no sistema.
- `created_at` (Data/Hora) — Data de criação da conta.

## 2. Tabela: `students` (Alunos)
Guarda o registo dos alunos apoiados pela organização.
- `id` (PK, Número/UUID) — Identificador único do aluno.
- `name` (Texto) — Nome do aluno (ex.: "Olka").
- `age` (Número) — Idade do aluno.
- `created_at` (Data/Hora) — Data de registo.

## 3. Tabela: `classes` (Turmas / Aulas)
Guarda as informações sobre cada disciplina ou aula.
- `id` (PK, Número/UUID) — Identificador único da turma.
- `title` (Texto) — Nome da aula (ex.: "Cooking Class").
- `room` (Texto) — Local (ex.: "Kitchen").
- `schedule_day` (Texto) — Dia da semana (ex.: "Tuesday").
- `start_time` (Hora) — Horário de início.
- `end_time` (Hora) — Horário de término.
- `teacher_id` (FK -> `users.id`) — Professor responsável pela turma.
- `primary_goal` (Texto) — Objetivo principal da sessão.
- `volunteer_role_desc` (Texto) — Função esperada do voluntário.
- `preparation_notes` (Texto) — Lista de materiais e preparação.

## 4. Tabela: `class_volunteers` (Alocação de Voluntários às Turmas)
Tabela de ligação entre Voluntários e Turmas.
- `class_id` (FK -> `classes.id`) — Identificador da turma.
- `volunteer_id` (FK -> `users.id`) — Identificador do voluntário alocado.

## 5. Tabela: `class_students` (Inscrição de Alunos nas Turmas)
Tabela de ligação entre Alunos e Turmas.
- `class_id` (FK -> `classes.id`) — Identificador da turma.
- `student_id` (FK -> `students.id`) — Identificador do aluno inscrito.

## 6. Tabela: `observations` (Conhecimento / Dicas sobre os Alunos)
Guarda todas as observações submetidas, pendentes e aprovadas.
- `id` (PK, Número/UUID) — Identificador único da observação.
- `student_id` (FK -> `students.id`) — Aluno sobre quem é a dica.
- `class_id` (FK -> `classes.id`) — Turma onde ocorreu a observação.
- `author_id` (FK -> `users.id`) — Voluntário que criou a observação.
- `validator_id` (FK -> `users.id`, Opcional) — Professor que aprovou/editou a observação.
- `target_column` (Texto / Enum: `WHAT_WORKS`, `WHAT_TO_AVOID`, `HOW_TO_COMMUNICATE`) — Coluna de destino no perfil do aluno.
- `topic_tag` (Texto, Opcional) — Tema (ex.: "Sensory", "Pacing").
- `content` (Texto) — A dica prática/observação.
- `status` (Texto / Enum: `PENDING`, `APPROVED`, `RETURNED`) — Estado da observação.
- `teacher_feedback` (Texto, Opcional) — Feedback do professor caso seja devolvida.
- `created_at` (Data/Hora) — Data de submissão.
- `validated_at` (Data/Hora, Opcional) — Data de aprovação/devolução.