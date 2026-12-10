@echo off
rem Backup do banco do Duelo de Cartas (XAMPP). Guarda em C:\xampp\htdocs\cartas\backups (os 14 mais novos).
rem Para rodar todo dia sozinho: Agendador de Tarefas do Windows > Criar Tarefa Basica > Diariamente >
rem   Iniciar um programa: C:\xampp\htdocs\cartas\scripts\backup.bat
rem O MySQL do XAMPP precisa estar ligado na hora.
"C:\xampp\php\php.exe" "%~dp0backup.php" --imagens
if errorlevel 1 pause
