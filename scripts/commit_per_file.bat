@echo off
setlocal EnableExtensions DisableDelayedExpansion

REM ============================================================================
REM AgroLedger - Per-File Separate Git Commit Automation
REM Usage:
REM   scripts\commit_per_file.bat                          (Interactive mode)
REM   scripts\commit_per_file.bat --auto                   (Auto commit all files)
REM   scripts\commit_per_file.bat --auto <folder>          (Auto commit folder)
REM   scripts\commit_per_file.bat --auto <folder> <type> <issue_id>
REM Example:
REM   If a folder has 5 changed/new files, this creates 5 separate git commits.
REM ============================================================================

pushd "%~dp0.." >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Could not locate repository root.
    exit /b 1
)

git rev-parse --is-inside-work-tree >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Not a valid Git repository.
    popd
    exit /b 1
)

set "AUTO_MODE=0"
set "TARGET_FOLDER="
set "FORCE_TYPE="
set "ISSUE_ID="

if /i "%~1"=="--auto" (
    set "AUTO_MODE=1"
    if not "%~2"=="" set "TARGET_FOLDER=%~2"
    if not "%~3"=="" set "FORCE_TYPE=%~3"
    if not "%~4"=="" set "ISSUE_ID=%~4"
) else (
    if not "%~1"=="" set "TARGET_FOLDER=%~1"
    if not "%~2"=="" set "FORCE_TYPE=%~2"
    if not "%~3"=="" set "ISSUE_ID=%~3"
)

if "%AUTO_MODE%"=="0" (
    echo.
    echo ==============================================================
    echo   AgroLedger - Separate Git Commit Per File
    echo ==============================================================
    if "%TARGET_FOLDER%"=="" (
        set /p "TARGET_FOLDER=Target folder (blank = entire repo): "
    )
    if "%FORCE_TYPE%"=="" (
        set /p "FORCE_TYPE=Commit type [auto/feat/fix/docs/chore/refactor] (default: auto): "
    )
    if "%ISSUE_ID%"=="" (
        set /p "ISSUE_ID=Issue ID e.g. ISSUE-001 (blank = none): "
    )
)

if /i "%FORCE_TYPE%"=="auto" set "FORCE_TYPE="
if "%TARGET_FOLDER%"=="." set "TARGET_FOLDER="

REM Normalize backslash to forward slash for git path matching
if not "%TARGET_FOLDER%"=="" (
    set "TARGET_FOLDER=%TARGET_FOLDER:\=/%"
)
if not "%TARGET_FOLDER%"=="" if "%TARGET_FOLDER:~-1%"=="/" (
    set "TARGET_FOLDER=%TARGET_FOLDER:~0,-1%"
)

REM Unstage any pre-staged changes so each commit strictly contains one file
git rev-parse --verify HEAD >nul 2>&1
if not errorlevel 1 (
    git reset -q HEAD -- . >nul 2>&1
)

set "TMP_LIST=%TEMP%\agroledger_git_files_%RANDOM%.txt"
if "%TARGET_FOLDER%"=="" (
    git -c core.quotepath=false status --porcelain=v1 -uall > "%TMP_LIST%"
) else (
    git -c core.quotepath=false status --porcelain=v1 -uall -- "%TARGET_FOLDER%" > "%TMP_LIST%"
)

set /a FILE_COUNT=0
for /f "usebackq delims=" %%L in ("%TMP_LIST%") do (
    set /a FILE_COUNT+=1
)

if %FILE_COUNT% EQU 0 (
    echo [INFO] No uncommitted files found.
    del /q "%TMP_LIST%" >nul 2>&1
    popd
    exit /b 0
)

echo.
echo [INFO] Found %FILE_COUNT% file(s) to commit separately:
echo --------------------------------------------------------------
for /f "usebackq delims=" %%L in ("%TMP_LIST%") do (
    echo   %%L
)
echo --------------------------------------------------------------

if "%AUTO_MODE%"=="0" (
    set "CONFIRM="
    set /p "CONFIRM=Proceed with %FILE_COUNT% separate commit(s)? [Y/n]: "
    if /i "%CONFIRM%"=="n" (
        echo [CANCELLED] No commits were created.
        del /q "%TMP_LIST%" >nul 2>&1
        popd
        exit /b 0
    )
)

set /a COMMITTED=0
set /a FAILED=0

for /f "usebackq delims=" %%L in ("%TMP_LIST%") do (
    call :CommitSingleLine "%%~L"
)

del /q "%TMP_LIST%" >nul 2>&1

echo.
echo ==============================================================
echo   Done! Committed: %COMMITTED% file(s), Failed: %FAILED%
echo ==============================================================
popd
if %FAILED% GTR 0 exit /b 1
exit /b 0

:CommitSingleLine
set "RAW_LINE=%~1"
set "STATUS=%RAW_LINE:~0,2%"
set "FILEPATH=%RAW_LINE:~3%"

REM Remove surrounding quotes if git emitted any
if [^%FILEPATH:~0,1%]==[^"] set "FILEPATH=%FILEPATH:~1,-1%"

REM Handle rename format "old -> new" if any slipped through
echo(%FILEPATH%| findstr /C:" -> " >nul 2>&1
if errorlevel 1 goto :DetermineAction
for /f "tokens=2 delims=>" %%R in ("%FILEPATH%") do set "FILEPATH=%%R"
set "FILEPATH=%FILEPATH:~1%"

:DetermineAction
set "ACTION=update"
if "%STATUS%"=="??" set "ACTION=add"
if "%STATUS:~0,1%"=="A" set "ACTION=add"
if "%STATUS:~1,1%"=="A" set "ACTION=add"
if "%STATUS:~0,1%"=="D" set "ACTION=remove"
if "%STATUS:~1,1%"=="D" set "ACTION=remove"

REM Determine conventional commit prefix
set "PREFIX=%FORCE_TYPE%"
if "%PREFIX%"=="" call :InferPrefix "%FILEPATH%"

set "ISSUE_TAG="
if not "%ISSUE_ID%"=="" set "ISSUE_TAG=[%ISSUE_ID%] "

set "COMMIT_MSG=%PREFIX%: %ISSUE_TAG%%ACTION% %FILEPATH%"

if "%ACTION%"=="remove" goto :StageRemove
git add -- "%FILEPATH%" >nul 2>&1
goto :DoCommit

:StageRemove
git rm -q -- "%FILEPATH%" >nul 2>&1
if errorlevel 1 git add -A -- "%FILEPATH%" >nul 2>&1

:DoCommit
git commit -m "%COMMIT_MSG%" -- "%FILEPATH%" >nul 2>&1
if errorlevel 1 goto :CommitFail
echo [OK]   %COMMIT_MSG%
set /a COMMITTED+=1
exit /b 0

:CommitFail
echo [FAIL] %FILEPATH%
set /a FAILED+=1
exit /b 0

:InferPrefix
set "P=%~1"
set "PREFIX=feat"

for %%F in ("%P%") do set "EXT=%%~xF"
if /i "%EXT%"==".md" set "PREFIX=docs"
if /i "%EXT%"==".bat" set "PREFIX=chore(scripts)"
if /i "%EXT%"==".sql" set "PREFIX=feat(db)"
if /i "%EXT%"==".css" set "PREFIX=style(ui)"
if /i "%EXT%"==".js" set "PREFIX=feat(ui)"

if /i "%P:~0,8%"==".github/" set "PREFIX=ci"
if /i "%P:~0,8%"=="scripts/" set "PREFIX=chore(scripts)"
if /i "%P:~0,4%"=="api/" set "PREFIX=feat(api)"
if /i "%P:~0,7%"=="config/" set "PREFIX=chore(config)"
if /i "%P:~0,9%"=="database/" set "PREFIX=feat(db)"
if /i "%P:~0,9%"=="includes/" set "PREFIX=feat(core)"
if /i "%P:~0,11%"=="assets/css/" set "PREFIX=style(ui)"
if /i "%P:~0,10%"=="assets/js/" set "PREFIX=feat(ui)"
if /i "%P:~0,6%"=="tests/" set "PREFIX=test"
if /i "%P%"==".gitignore" set "PREFIX=chore(git)"
if /i "%P%"==".gitattributes" set "PREFIX=chore(git)"
if /i "%P%"==".htaccess" set "PREFIX=chore(security)"
if /i "%P%"=="VERSION" set "PREFIX=chore(release)"
if /i "%P%"=="CHANGELOG.md" set "PREFIX=docs(release)"
exit /b 0
