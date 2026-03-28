# Talker App

Talker is a personal accessibility app for translating dysarthric speech into clear, understandable language.

This is not being designed as a polished SaaS product first. The goal is simple: get something working that can help in real conversations as fast as possible.

## Goal

The app should help a person with dysarthric speech communicate more easily by combining:

- speech input
- context-aware interpretation
- correction-based learning
- conversation memory

The focus is on recovering intended meaning, not just producing a literal transcript.

## Core Vision

The app should act like a real-time communication bridge:

1. The user speaks.
2. The system interprets what was most likely meant.
3. The app displays clean text and can optionally speak it aloud.
4. The user can correct mistakes so the system improves over time.

## The 3 Core Features

## 1. Context Profiles

The app needs settable base context prompts stored in the database.

Example context:
- attending Laracon
- talking to Laravel developers
- discussing the `pest-e2e` package

Why this matters:
Speech interpretation becomes much more accurate when the system already knows the likely setting, topics, and vocabulary.

A context profile may include:
- name
- start time
- end time
- active flag
- summary / context prompt
- expected terms or protected vocabulary

Example:
- Laracon
- Laravel
- Pest
- pest-e2e
- Playwright
- accessibility

The active context should be injected into the interpretation prompt for every request.

## 2. Training Mode

The app needs a training mode where the user has a conversation with an AI model.

Flow:
1. The user speaks or types.
2. The AI responds with what it understood.
3. The user corrects the text if needed.
4. The correction is saved.
5. The system uses those corrections later to improve interpretation.

Important idea:
This does not need heavy machine learning at first.

Learning can begin with simple retrieval:
- store raw input
- store AI interpretation
- store user correction
- later retrieve similar examples and inject them into prompts

This creates a personal dataset of:
- how the user was misunderstood
- what they actually meant

That dataset is one of the most valuable parts of the app.

## 3. Always Listening / Conversation Memory Mode

The app should eventually support an always-listening mode so it understands the full conversation context.

Why this matters:
Meaning often depends on:
- what the other person just asked
- what topic is already being discussed
- whether the user is answering a question or starting a new topic

Example:
If someone asks, “What package was that again?” then the system should use the previous conversation context when interpreting the reply.

This feature may start with a simpler version:
- store recent conversation turns
- use recent turns as context for interpretation

Later, it can become a true always-listening mode with rolling conversation memory.

## Design Principles

- prioritize working software over perfect architecture
- optimize for real-world usefulness
- preserve intended meaning conservatively
- avoid inventing information
- make correction easy and fast
- build for one real user first

## Early Development Priorities

1. Training mode with a text/voice chat loop
2. Save user corrections
3. Context profiles in the database
4. Prompt building using active context
5. Retrieval of past corrections
6. Conversation history support

## Non-Goals for the First Versions

- SaaS concerns
- multi-tenant architecture
- perfect code quality
- over-engineered abstractions
- large-scale infrastructure

## Success Criteria

A successful early version is one where:
- the user can say something
- the system returns a clear interpretation
- the user can correct it quickly
- those corrections help future results
- conversation becomes easier in real life

That is the target.
