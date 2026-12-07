# ADR-0001: Modular monolith

Status: Proposed
Date: 7 December 2026

## Context
ProfitLens is early-stage, built by a small team, and has tightly related transactional workflows. Microservices would add distributed transactions and deployment overhead before measured need.

## Decision
Use one Laravel application with explicit domain modules, one MySQL transactional database, durable queues and private object storage. External OCR/AI, email and billing integrations sit behind adapters.

## Consequences
Simpler atomic posting and local development; strict module ownership and test boundaries are required. Scale API and workers horizontally first. Extract a module only when measured throughput, fault isolation or team ownership justifies it.
