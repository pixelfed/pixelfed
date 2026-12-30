# Contributing

## Bug Reports
To encourage active collaboration, Pixelfed strongly encourages pull requests, not just bug reports. "Bug reports" may also be sent in the form of a pull request containing a failing test.
    
However, if you file a bug report, your issue should contain a title and a clear description of the issue. You should also include as much relevant information as possible and a code sample that demonstrates the issue. The goal of a bug report is to make it easy for yourself - and others - to replicate the bug and develop a fix.
    
Remember, bug reports are created in the hope that others with the same problem will be able to collaborate with you on solving it. Do not expect that the bug report will automatically see any activity or that others will jump to fix it. Creating a bug report serves to help yourself and others start on the path of fixing the problem.

## Core Development Discussion
Informal discussion regarding bugs, new features, and implementation of existing features takes place on [discord](https://discord.gg/VDhM32hbUK) or in the [```#pixeldev```](https://matrix.to/#/#pixeldev:matrix.org) channel matrix.

## Branches
If you want to contribute to this repository, please file your pull request against the `staging` branch. 

Pixelfed Beta currently uses the `dev` branch for deployable code. When v1.0 is released, the stable branch will be changed to `master`, with `dev` branch being used for development and testing.

## Web UI
The web UI lives in ```resources/js``` and ```resources/css``` and is built with Vite. You need Node.js 24 or newer (see ```.node-version```).

- ```npm ci``` installs the exact versions from ```package-lock.json```
- ```npm run dev``` starts the Vite dev server with hot reload
- ```npm test``` runs the Vitest unit tests (files named ```*.test.ts``` under ```resources/js/__tests__```)
- ```npm run build``` type checks and builds into ```public/build```

Build output in ```public/build``` is not committed, so do not add it to your pull request. Commit ```package-lock.json``` whenever you change ```package.json```.

## Security Vulnerabilities
If you discover a security vulnerability within Pixelfed, please send an email to Daniel Supernault at hello@pixelfed.org. All security vulnerabilities will be promptly addressed.
