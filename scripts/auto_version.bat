@echo off
setlocal EnableExtensions DisableDelayedExpansion

REM ============================================================================
REM AgroLedger - Automatic Semantic Version & Git Tag Generator
REM Usage:
REM   scripts\auto_version.bat                       (Interactive menu)
REM   scripts\auto_version.bat show                  (Show current version & tag)
REM   scripts\auto_version.bat init                  (Tag initial VERSION as vX.Y.Z)
REM   scripts\auto_version.bat fix "Message"         (Bump PATCH:  v1.0.0 -> v1.0.1)
REM   scripts\auto_version.bat feature "Message"     (Bump MINOR:  v1.0.1 -> v1.1.0)
REM   scripts\auto_version.bat upgrade "Message"     (Bump MAJOR:  v1.1.0 -> v2.0.0)
REM Optional 3rd arg: --push (pushes commits and tags to origin if configured)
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

set "ACTION=%~1"
set "RELEASE_NOTE=%~2"
set "PUSH_FLAG=%~3"

call :ReadCurrentVersion

if not "%ACTION%"=="" goto :ParseAction

echo.
echo ==============================================================
echo   AgroLedger - Git Version Auto Generator
echo ==============================================================
echo   Current VERSION file : %CUR_VER%
echo   Latest Git Tag       : %LATEST_TAG%
echo --------------------------------------------------------------
echo   1. Issue / Bug Fix   (PATCH  -^> v%NEXT_PATCH%)
echo   2. New Feature       (MINOR  -^> v%NEXT_MINOR%)
echo   3. Major Upgrade     (MAJOR  -^> v%NEXT_MAJOR%)
echo   4. Init Current Tag  (Tag v%CUR_VER% without bumping)
echo   5. Show Status Only
echo   0. Cancel
echo ==============================================================
set /p "CHOICE=Select release type [1/2/3/4/5/0]: "
goto :AfterChoice

:ParseAction
set "CHOICE="
if /i "%ACTION%"=="fix" set "CHOICE=1"
if /i "%ACTION%"=="patch" set "CHOICE=1"
if /i "%ACTION%"=="feature" set "CHOICE=2"
if /i "%ACTION%"=="minor" set "CHOICE=2"
if /i "%ACTION%"=="upgrade" set "CHOICE=3"
if /i "%ACTION%"=="major" set "CHOICE=3"
if /i "%ACTION%"=="init" set "CHOICE=4"
if /i "%ACTION%"=="show" set "CHOICE=5"

:AfterChoice

if "%CHOICE%"=="0" (
    echo [CANCELLED]
    popd
    exit /b 0
)

if "%CHOICE%"=="5" (
    echo.
    echo Current Version : v%CUR_VER%
    echo Latest Git Tag  : %LATEST_TAG%
    if not "%LATEST_TAG%"=="none" (
        echo Commits since %LATEST_TAG%:
        git log "%LATEST_TAG%..HEAD" --oneline
    ) else (
        git log -n 10 --oneline 2>nul
    )
    popd
    exit /b 0
)

set "RELEASE_TYPE="
set "NEW_VER="
if "%CHOICE%"=="1" (
    set "RELEASE_TYPE=Bug Fix / Issue Resolution"
    set "NEW_VER=%NEXT_PATCH%"
)
if "%CHOICE%"=="2" (
    set "RELEASE_TYPE=New Feature"
    set "NEW_VER=%NEXT_MINOR%"
)
if "%CHOICE%"=="3" (
    set "RELEASE_TYPE=Major Upgrade"
    set "NEW_VER=%NEXT_MAJOR%"
)
if "%CHOICE%"=="4" (
    set "RELEASE_TYPE=Initial Release"
    set "NEW_VER=%CUR_VER%"
)

if "%NEW_VER%"=="" (
    echo [ERROR] Invalid selection or action "%ACTION%".
    popd
    exit /b 1
)

REM Check for uncommitted changes before tagging
set "DIRTY_COUNT=0"
for /f "delims=" %%S in ('git status --porcelain') do set /a DIRTY_COUNT+=1
if %DIRTY_COUNT% EQU 0 goto :CheckExistingTag

echo.
echo [WARNING] %DIRTY_COUNT% uncommitted file^(s^) detected in working tree.
if not "%ACTION%"=="" goto :DirtyFail
set /p "AUTO_COMMIT_FIRST=Run per-file commit script first? [Y/n]: "
if /i "%AUTO_COMMIT_FIRST%"=="n" goto :DirtyAborted
call "%~dp0commit_per_file.bat" --auto
if errorlevel 1 (
    echo [ERROR] Per-file commit failed. Resolve before releasing.
    popd
    exit /b 1
)
goto :CheckExistingTag

:DirtyAborted
echo [ABORTED] Please commit changes before generating a version tag.
popd
exit /b 1

:DirtyFail
echo [ERROR] Working tree has uncommitted changes. Commit files first ^(scripts\commit_per_file.bat^).
popd
exit /b 1

:CheckExistingTag
REM Check if tag already exists
git rev-parse -q --verify "refs/tags/v%NEW_VER%" >nul 2>&1
if not errorlevel 1 (
    echo [ERROR] Git tag v%NEW_VER% already exists!
    popd
    exit /b 1
)

if not "%RELEASE_NOTE%"=="" goto :HaveReleaseNote
if "%ACTION%"=="" set /p "RELEASE_NOTE=Release summary ^(e.g. Fixed rate calculation^): "
:HaveReleaseNote
if "%RELEASE_NOTE%"=="" set "RELEASE_NOTE=%RELEASE_TYPE%"

REM Get ISO date (YYYY-MM-DD) reliably via PowerShell or wmic fallback
for /f "delims=" %%D in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd" 2^>nul') do set "TODAY=%%D"
if "%TODAY%"=="" set "TODAY=%DATE%"

REM Write VERSION file (no trailing spaces)
> "VERSION" echo %NEW_VER%

REM Update CHANGELOG.md by prepending new release entry
call :UpdateChangelog "%NEW_VER%" "%TODAY%" "%RELEASE_TYPE%" "%RELEASE_NOTE%"

REM Commit VERSION and CHANGELOG.md as separate commits (only if changed)
git add -- "VERSION"
git diff --cached --quiet -- "VERSION"
if errorlevel 1 (
    git commit -m "chore(release): bump version to v%NEW_VER%" -- "VERSION" >nul
    if errorlevel 1 (
        echo [ERROR] Failed to commit VERSION file.
        popd
        exit /b 1
    )
)

git add -- "CHANGELOG.md"
git diff --cached --quiet -- "CHANGELOG.md"
if errorlevel 1 (
    git commit -m "docs(release): update changelog for v%NEW_VER%" -- "CHANGELOG.md" >nul
    if errorlevel 1 (
        echo [ERROR] Failed to commit CHANGELOG.md.
        popd
        exit /b 1
    )
)

REM Create annotated git tag
git tag -a "v%NEW_VER%" -m "v%NEW_VER% - %RELEASE_TYPE%: %RELEASE_NOTE%"
if errorlevel 1 (
    echo [ERROR] Failed to create git tag v%NEW_VER%.
    popd
    exit /b 1
)

echo.
echo ==============================================================
echo   Release Generated Successfully!
echo   Version : v%NEW_VER%
echo   Type    : %RELEASE_TYPE%
setlocal EnableDelayedExpansion
echo   Summary : !RELEASE_NOTE!
endlocal
echo ==============================================================

REM Push if origin remote exists
git remote get-url origin >nul 2>&1
if errorlevel 1 goto :NoRemote
if /i "%PUSH_FLAG%"=="--push" (
    git push origin HEAD --tags
    goto :EndScript
)
if "%ACTION%"=="" (
    set /p "DO_PUSH=Push commit and tag v%NEW_VER% to origin? [y/N]: "
    if /i "%DO_PUSH%"=="y" git push origin HEAD --tags
)
goto :EndScript

:NoRemote
echo [INFO] No 'origin' remote configured yet. Tag v%NEW_VER% saved locally.

:EndScript
popd
exit /b 0

:ReadCurrentVersion
set "CUR_VER=0.1.0"
if exist "VERSION" (
    set /p CUR_VER=<"VERSION"
)
REM Trim spaces
set "CUR_VER=%CUR_VER: =%"
if "%CUR_VER:~0,1%"=="v" set "CUR_VER=%CUR_VER:~1%"
if "%CUR_VER%"=="" set "CUR_VER=0.1.0"

set "LATEST_TAG=none"
for /f "delims=" %%T in ('git describe --tags --abbrev^=0 2^>nul') do set "LATEST_TAG=%%T"

for /f "tokens=1,2,3 delims=." %%A in ("%CUR_VER%") do (
    set /a MAJ=%%A 2>nul
    set /a MIN=%%B 2>nul
    set /a PAT=%%C 2>nul
)
if not defined MAJ set /a MAJ=0
if not defined MIN set /a MIN=1
if not defined PAT set /a PAT=0

set /a PAT_NEXT=PAT + 1
set /a MIN_NEXT=MIN + 1
set /a MAJ_NEXT=MAJ + 1

set "NEXT_PATCH=%MAJ%.%MIN%.%PAT_NEXT%"
set "NEXT_MINOR=%MAJ%.%MIN_NEXT%.0"
set "NEXT_MAJOR=%MAJ_NEXT%.0.0"
exit /b 0

:UpdateChangelog
set "V_NUM=%~1"
set "V_DATE=%~2"
set "V_TYPE=%~3"
set "V_NOTE=%~4"
set "TMP_CL=%TEMP%\agroledger_cl_%RANDOM%.md"

> "%TMP_CL%" (
    echo # AgroLedger Changelog
    echo.
    echo ## [v%V_NUM%] - %V_DATE% ^(%V_TYPE%^)
    setlocal EnableDelayedExpansion
    echo - !V_NOTE!
    endlocal
)

if not "%LATEST_TAG%"=="none" (
    >> "%TMP_CL%" echo.
    >> "%TMP_CL%" echo ### Changes since %LATEST_TAG%
    for /f "delims=" %%C in ('git log "%LATEST_TAG%..HEAD" --pretty^=format:"- %%s (%%h)"') do (
        >> "%TMP_CL%" echo %%C
    )
) else (
    git rev-parse --verify HEAD >nul 2>&1
    if not errorlevel 1 (
        >> "%TMP_CL%" echo.
        >> "%TMP_CL%" echo ### Included Commits
        for /f "delims=" %%C in ('git log -n 30 --pretty^=format:"- %%s (%%h)"') do (
            >> "%TMP_CL%" echo %%C
        )
    )
)

>> "%TMP_CL%" echo.

if exist "CHANGELOG.md" (
    for /f "usebackq skip=1 delims=" %%L in ("CHANGELOG.md") do (
        >> "%TMP_CL%" echo(%%L
    )
)

move /y "%TMP_CL%" "CHANGELOG.md" >nul
exit /b 0
