# SPEC.md - Especificação do Produto: Iskra

## 1. Visão Geral do Produto
O **Iskra** é uma plataforma centralizada de gestão de conhecimento para organizações de voluntariado/ensino. Transforma conversas informais em conhecimento estruturado, validado e seguro sobre os alunos, garantindo continuidade e retenção de informação quando os voluntários mudam.

## 2. Papéis de Utilizador (Roles & RBAC)
* **Coordenador (`COORDINATOR`):** Gere utilizadores, atribui papéis e organiza o calendário de turmas e alocações.
* **Professor (`TEACHER`):** Define os objetivos das aulas, o contexto pedagógico e valida/edita observações submetidas pelos voluntários.
* **Voluntário (`VOLUNTEER`):** Consulta a agenda semanal, lê os perfis de suporte dos alunos das suas turmas e submete observações práticas.

## 3. Regras de Negócio e Privacidade
1. **Acesso Restrito ao Voluntário:** Um voluntário só pode ver as turmas em que está ativamente alocado na semana atual e só pode aceder aos perfis dos alunos inscritos nessas mesmas turmas.
2. **Acesso Restrito ao Professor:** Um professor só visualiza e valida observações pendentes das turmas que leciona.
3. **Validação Obrigatória:** Nenhuma observação submetida por um voluntário é publicada na ficha do aluno sem ser aprovada pelo professor responsável.
4. **Proteção de Dados Sensíveis:** Estritamente proibida a recolha ou visualização de dados médicos, clínicos ou diagnósticos.

## 4. Requisitos Funcionais Principais (Core Features)

### FR1: Autenticação e Perfis
- Login com e-mail e palavra-passe.
- Redirecionamento e interface adaptados ao papel do utilizador.

### FR2: Gestão de Turmas e Calendário (Coordenador)
- Criar e editar turmas (nome, sala, dia da semana, horário).
- Associar 1 professor, voluntários e alunos a cada turma.

### FR3: Consulta Semanal "My Week" (Voluntário)
- Visualizar os cartões das turmas atribuídas para a semana.
- Aceder ao detalhe da turma (objetivos, papel na sessão, lista de alunos).

### FR4: Ficha do Aluno (Todos os Papéis com Permissão)
- Exibir informação do aluno organizada em 3 colunas visuais principais:
  1. **What works** (O que funciona)
  2. **What to avoid** (O que evitar)
  3. **How to communicate** (Como comunicar)
- Cada cartão exibe a dica validada, a data e um marcador de tema (ex.: *Sensory*, *Pacing*).

### FR5: Submissão de Observação (Voluntário)
- Formulario de criação simples com 3 campos:
  1. **Coluna de Destino** (O que funciona / O que evitar / Como comunicar).
  2. **Tema/Categoria Opcional** (ex.: Sensory, Pacing, Communication).
  3. **Texto da Dica Prática** (caixa de texto única).
- O estado inicial da submissão é `PENDING`.

### FR6: Moderação e Validação (Professor)
- Painel "My Reviews" com lista de observações em estado `PENDING`.
- **Ação 1 - Aprovar/Editar (`Edit and approve`):** Permite corrigir o texto e altera o estado para `APPROVED`, publicando o cartão no perfil do aluno.
- **Ação 2 - Devolver (`Reject with feedback`):** Permite inserir uma nota justificativa e altera o estado para `RETURNED`.

### FR7: Re-submissão de Observação (Voluntário)
- No painel "My Contributions", o voluntário visualiza observações com estado `RETURNED` e o feedback do professor.
- O voluntário pode editar a observação e re-submeter, alterando o estado de volta para `PENDING`.

## 5. Fora de Âmbito (Out of Scope para o MVP)
- Chat em tempo real.
- Notificações por e-mail ou SMS.
- Controlo automático de assiduidade.
- Registo de informações médicas ou confidenciais.