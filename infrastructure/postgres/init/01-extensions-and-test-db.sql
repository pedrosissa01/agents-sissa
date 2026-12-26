-- Executado apenas na primeira inicialização do volume.
CREATE EXTENSION IF NOT EXISTS vector;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- Banco isolado para a suíte de testes automatizados.
CREATE DATABASE sissa_agents_test;
\c sissa_agents_test
CREATE EXTENSION IF NOT EXISTS vector;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
